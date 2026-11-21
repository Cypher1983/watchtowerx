<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\EmailBodyHelper;
use App\Models\EmailFieldExtraction;
use App\Models\EmailMailbox;
use App\Models\EmailRoutingRule;
use App\Services\SystemServices\PublicAddressGuard;
use App\Services\SystemServices\TimezoneService;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\DomCrawler\Crawler;
use Webklex\IMAP\Facades\Client;

class EmailMonitorService
{
    private const MAX_BODY_PREVIEW_LENGTH = 500;

    private const TELEGRAM_MAX_LENGTH = 4096;

    private const HANDLED_LOOKUP_CHUNK = 500;

    public function __construct(
        private readonly TelegramService $telegramService,
        private readonly PublicAddressGuard $addressGuard,
    ) {}

    public function processMailbox(EmailMailbox $mailbox): int
    {
        $messages = $this->unseenMessages($mailbox);

        $rules = $mailbox->routingRules()->with('fieldExtractions', 'telegramConfig')->active()->get();
        $processedCount = 0;

        // A mailbox that leaves messages unseen gets them back on every run, so it
        // remembers which ones it has handled instead.
        $tracksHandled = ! $mailbox->mark_as_seen;
        $handledKeys = $tracksHandled ? $this->handledKeys($mailbox, $messages) : [];

        foreach ($messages as $message) {
            $key = $tracksHandled ? $this->messageKey($message, $mailbox) : null;

            if ($key !== null && isset($handledKeys[$key])) {
                continue;
            }

            $rule = $this->matchRule($message, $rules);

            if ($rule === null) {
                $this->markHandled($mailbox, $message, $key);

                continue;
            }

            try {
                $this->processMessage($message, $rule, $mailbox->name);
            } catch (\Throwable $e) {
                // Left unseen so the next run retries it; marking it seen would lose it.
                Log::error('EmailMonitorService: failed to process message; will retry next run', [
                    'mailbox' => $mailbox->name,
                    'rule' => $rule->name,
                    'error' => $e->getMessage(),
                ]);

                continue;
            }

            $processedCount++;
            $this->markHandled($mailbox, $message, $key);
        }

        $mailbox->update(['last_checked_at' => now()]);

        return $processedCount;
    }

    /**
     * Marks every message waiting in the mailbox as handled without forwarding any,
     * so switching monitoring on does not send a backlog. Returns how many it skipped.
     */
    public function skipExisting(EmailMailbox $mailbox): int
    {
        $messages = $this->unseenMessages($mailbox);

        $tracksHandled = ! $mailbox->mark_as_seen;
        $handledKeys = $tracksHandled ? $this->handledKeys($mailbox, $messages) : [];
        $skipped = 0;

        foreach ($messages as $message) {
            $key = $tracksHandled ? $this->messageKey($message, $mailbox) : null;

            if ($key !== null && isset($handledKeys[$key])) {
                continue;
            }

            $this->markHandled($mailbox, $message, $key);
            $skipped++;
        }

        return $skipped;
    }

    /**
     * Connects to the mailbox and fetches its unseen messages.
     */
    private function unseenMessages(EmailMailbox $mailbox): iterable
    {
        // Checked right before connecting: DNS can change after the host was validated.
        if (! $this->addressGuard->isPublicHost((string) $mailbox->host)) {
            throw new RuntimeException("Mailbox host for {$mailbox->name} does not resolve to a public address.");
        }

        $client = Client::make([
            'host' => $mailbox->host,
            'port' => $mailbox->port,
            'encryption' => $mailbox->encryption === 'none' ? false : $mailbox->encryption,
            'validate_cert' => true,
            'username' => $mailbox->username,
            'password' => $mailbox->password,
            'protocol' => 'imap',
        ]);

        $client->connect();

        return $client->getFolder($mailbox->folder)->query()->unseen()->get();
    }

    /**
     * Flags the message seen, or — for a mailbox that leaves messages unseen —
     * records it as handled so the next run skips it.
     */
    private function markHandled(EmailMailbox $mailbox, $message, ?string $key): void
    {
        if ($mailbox->mark_as_seen) {
            $message->setFlag('Seen');

            return;
        }

        if ($key !== null) {
            $mailbox->processedMessages()->firstOrCreate(['message_key' => $key], ['processed_at' => now()]);
        }
    }

    /**
     * The keys of the fetched messages this mailbox has already handled.
     *
     * @return array<string, bool>
     */
    private function handledKeys(EmailMailbox $mailbox, iterable $messages): array
    {
        $keys = [];

        foreach ($messages as $message) {
            $keys[] = $this->messageKey($message, $mailbox);
        }

        return collect($keys)
            ->chunk(self::HANDLED_LOOKUP_CHUNK)
            ->flatMap(fn ($chunk) => $mailbox->processedMessages()->whereIn('message_key', $chunk->all())->pluck('message_key'))
            ->mapWithKeys(fn (string $key) => [$key => true])
            ->all();
    }

    /**
     * Identifies a message across runs: its Message-ID header, else its UID in the
     * mailbox folder. Hashed to a fixed length.
     */
    private function messageKey($message, EmailMailbox $mailbox): string
    {
        $messageId = trim((string) $message->getMessageId());

        return hash('sha256', $messageId !== ''
            ? "id:{$messageId}"
            : "uid:{$mailbox->folder}:{$message->getUid()}");
    }

    private function matchRule($message, $rules): ?EmailRoutingRule
    {
        $subject = (string) $message->getSubject();
        $fromList = $message->getFrom();
        $fromEmail = '';
        $fromName = '';

        if (! empty($fromList)) {
            $from = $fromList[0];
            $fromEmail = trim(($from->mailbox ?? '').'@'.($from->host ?? ''));
            $fromName = trim($from->personal ?? '');
        }

        Log::debug('[matchRule] subject='.$subject.' fromEmail='.$fromEmail.' fromName='.$fromName);

        foreach ($rules as $rule) {
            $matched = $this->ruleMatches($rule, $subject, $fromEmail, $fromName);
            Log::debug('[matchRule] rule="'.$rule->name.'" matched='.($matched ? 'YES' : 'NO'));
            if ($matched) {
                return $rule;
            }
        }

        return null;
    }

    private function ruleMatches(EmailRoutingRule $rule, string $subject, string $fromEmail, string $fromName): bool
    {
        $conditions = [];

        if ($rule->subject_contains !== null && $rule->subject_contains !== '') {
            $r = stripos($subject, $rule->subject_contains) !== false;
            Log::debug('[ruleMatches] subject_contains="'.$rule->subject_contains.'" => '.($r ? 'T' : 'F'));
            $conditions[] = $r;
        }

        if ($rule->subject_regex !== null && $rule->subject_regex !== '') {
            $r = (bool) @preg_match($rule->subject_regex, $subject);
            Log::debug('[ruleMatches] subject_regex="'.$rule->subject_regex.'" => '.($r ? 'T' : 'F'));
            $conditions[] = $r;
        }

        if ($rule->from_contains !== null && $rule->from_contains !== '') {
            $needle = strtolower($rule->from_contains);
            $r = str_contains(strtolower($fromEmail), $needle)
                || str_contains(strtolower($fromName), $needle);
            Log::debug('[ruleMatches] from_contains="'.$rule->from_contains.'" => '.($r ? 'T' : 'F'));
            $conditions[] = $r;
        }

        if ($rule->from_regex !== null && $rule->from_regex !== '') {
            $r = (bool) @preg_match($rule->from_regex, $fromEmail);
            Log::debug('[ruleMatches] from_regex="'.$rule->from_regex.'" => '.($r ? 'T' : 'F'));
            $conditions[] = $r;
        }

        // No conditions = match everything (catch-all rule)
        if (empty($conditions)) {
            return true;
        }

        return $rule->match_mode === 'any'
            ? in_array(true, $conditions, true)
            : ! in_array(false, $conditions, true);
    }

    private function processMessage($message, EmailRoutingRule $rule, string $mailboxName): void
    {
        $fromList = $message->getFrom();
        $fromEmail = '';
        $fromName = '';

        if (! empty($fromList)) {
            $from = $fromList[0];
            $fromEmail = trim(($from->mailbox ?? '').'@'.($from->host ?? ''));
            $fromName = trim($from->personal ?? $fromEmail);
        }

        // Built-in context fields (always available without extraction rules)
        $context = [
            'subject' => (string) $message->getSubject(),
            'from_email' => $fromEmail,
            'from_name' => $fromName ?: $fromEmail,
            'received_at' => now()->format(TimezoneService::DISPLAY_DATETIME),
            'mailbox_name' => $mailboxName,
            'body_text' => $this->buildBodyPreview($message),
        ];

        // Run each configured field extraction
        foreach ($rule->fieldExtractions as $extraction) {
            $context[$extraction->field_name] = $this->extractField($message, $extraction);
        }

        // Render template: replace {key} with escapeMarkdownV2(value)
        $rendered = $rule->message_template;
        foreach ($context as $key => $value) {
            $escaped = $this->telegramService->escapeMarkdownV2((string) $value);
            $rendered = str_replace('{'.$key.'}', $escaped, $rendered);
        }

        // Prepend optional bold header
        if ($rule->header_text !== null && $rule->header_text !== '') {
            $escapedHeader = $this->telegramService->escapeMarkdownV2($rule->header_text);
            $rendered = "*{$escapedHeader}*\n\n".$rendered;
        }

        // Enforce Telegram hard limit
        $rendered = mb_substr($rendered, 0, self::TELEGRAM_MAX_LENGTH);

        if ($rule->telegramConfig === null) {
            return;
        }

        $result = $this->telegramService->sendMessageByConfig($rule->telegramConfig->name, $rendered, 'MarkdownV2', (bool) $rule->disable_link_preview);

        // A failed send must not count as handled. The global kill-switch does: those
        // messages are deliberately dropped, not queued for a burst on re-enable.
        if (! $result['success'] && empty($result['disabled'])) {
            throw new RuntimeException('Telegram send failed: '.($result['error'] ?? $result['message'] ?? 'unknown error'));
        }
    }

    private function extractField($message, EmailFieldExtraction $extraction): string
    {
        $source = $this->resolveSource($message, $extraction->source);

        $result = match ($extraction->extraction_type) {
            'xpath' => $this->extractXpath($source, $extraction->pattern, $extraction->source),
            'regex' => $this->extractRegex($source, $extraction->pattern),
            'css_selector' => $this->extractCss($source, $extraction->pattern, $extraction->attribute),
            'full_text' => $this->extractFullText($source),
            'first_link' => $this->extractFirstLink($source, $extraction->pattern),
            default => '',
        };

        // Fallback if empty (the fallback itself is optional)
        if ($result === '') {
            $result = (string) $extraction->fallback;
        }

        // Truncate if max_length is set
        if ($extraction->max_length !== null && mb_strlen($result) > $extraction->max_length) {
            $result = mb_substr($result, 0, $extraction->max_length);
        }

        return (string) $result;
    }

    private function resolveSource($message, string $source): string
    {
        return match ($source) {
            'html_body' => (string) ($message->getHTMLBody() ?? ''),
            'text_body' => (string) ($message->getTextBody() ?? ''),
            'subject' => (string) $message->getSubject(),
            'from_email' => $this->buildFromEmail($message),
            'headers' => $this->buildHeadersString($message),
            default => '',
        };
    }

    private function extractXpath(string $html, ?string $pattern, string $source): string
    {
        if ($pattern === null || $pattern === '') {
            return '';
        }

        // For xpath, source must be HTML
        $content = $html;
        if ($source === 'text_body') {
            // XPath on text body makes no sense; return empty
            return '';
        }

        $parsedBody = EmailBodyHelper::extractBodyPart($content);
        $content = $parsedBody['content'];

        $doc = new DOMDocument;
        libxml_use_internal_errors(true);
        @$doc->loadHTML('<?xml encoding="UTF-8">'.$content);
        libxml_clear_errors();

        $xpath = new DOMXPath($doc);
        $nodes = $xpath->query($pattern);

        if ($nodes === false || $nodes->length === 0) {
            return '';
        }

        return $this->cleanNodeText($nodes->item(0));
    }

    private function extractRegex(string $source, ?string $pattern): string
    {
        if ($pattern === null || $pattern === '') {
            return '';
        }

        $matches = [];
        if (@preg_match($pattern, $source, $matches)) {
            return trim($matches[1] ?? $matches[0] ?? '');
        }

        return '';
    }

    private function extractCss(string $html, ?string $pattern, ?string $attribute): string
    {
        if ($pattern === null || $pattern === '') {
            return '';
        }

        try {
            $crawler = new Crawler($html);
            $node = $crawler->filter($pattern)->first();

            if ($node->count() === 0) {
                return '';
            }

            if ($attribute !== null && $attribute !== '') {
                return trim($node->attr($attribute) ?? '');
            }

            return trim($node->text(''));
        } catch (\Throwable) {
            return '';
        }
    }

    private function extractFullText(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/', ' ', $text));
    }

    private function extractFirstLink(string $source, ?string $pattern): string
    {
        $regex = $pattern ?: '/https?:\/\/\S+/i';
        $matches = [];
        if (@preg_match($regex, $source, $matches)) {
            return trim($matches[1] ?? $matches[0]);
        }

        return '';
    }

    private function cleanNodeText(\DOMNode $node): string
    {
        $doc = new DOMDocument;
        foreach ($node->childNodes as $child) {
            $doc->appendChild($doc->importNode($child, true));
        }
        $html = $doc->saveHTML() ?: (string) $node->nodeValue;
        $text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = strip_tags($text);

        return trim((string) preg_replace('/\s+/', ' ', $text));
    }

    private function buildBodyPreview($message): string
    {
        $text = $message->getTextBody() ?: strip_tags((string) ($message->getHTMLBody() ?? ''));
        $text = trim((string) preg_replace('/\s+/', ' ', (string) $text));

        return mb_substr($text, 0, self::MAX_BODY_PREVIEW_LENGTH);
    }

    private function buildFromEmail($message): string
    {
        $fromList = $message->getFrom();
        if (empty($fromList)) {
            return '';
        }
        $from = $fromList[0];

        return trim(($from->mailbox ?? '').'@'.($from->host ?? ''));
    }

    private function buildHeadersString($message): string
    {
        try {
            return (string) $message->getHeader()->raw;
        } catch (\Throwable) {
            return '';
        }
    }
}
