<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\EmailMailbox;
use App\Models\EmailRoutingRule;
use App\Models\TelegramConfig;
use Illuminate\Database\Seeder;

/**
 * Seeds the two existing hardcoded mailboxes (RA Support and Sanral) into the
 * new dynamic email monitoring tables, preserving all existing routing logic.
 *
 * Run once after migrating: php artisan db:seed --class=EmailMailboxSeeder
 * Then verify output with:  php artisan email:monitor-mailboxes --mailbox="RA Support"
 */
class EmailMailboxSeeder extends Seeder
{
    public function run(): void
    {
        $sasolConfig = TelegramConfig::where('name', 'sasol')->first();
        $supportConfig = TelegramConfig::where('name', 'support')->first();

        // ── Mailbox 1: RA Support ─────────────────────────────────────────────
        $raSupport = EmailMailbox::firstOrCreate(
            ['name' => 'RA Support'],
            [
                'host' => env('IMAP_SUPPORT_HOST', 'mail.example.com'),
                'port' => (int) env('IMAP_SUPPORT_PORT', 993),
                'encryption' => env('IMAP_SUPPORT_ENCRYPTION', 'ssl'),
                'username' => env('IMAP_SUPPORT_USERNAME', 'rasupport@consulteaze.com'),
                'password' => env('IMAP_SUPPORT_PASSWORD', ''),
                'folder' => 'INBOX',
                'mark_as_seen' => true,
                'is_active' => true,
            ],
        );

        $this->seedRaSupportRules($raSupport, $sasolConfig, $supportConfig);

        // ── Mailbox 2: Sanral Tipoffs ─────────────────────────────────────────
        $sanral = EmailMailbox::firstOrCreate(
            ['name' => 'Sanral Tipoffs'],
            [
                'host' => env('IMAP_SANRAL_HOST', 'mail.example.com'),
                'port' => (int) env('IMAP_SANRAL_PORT', 993),
                'encryption' => env('IMAP_SANRAL_ENCRYPTION', 'ssl'),
                'username' => env('IMAP_SANRAL_USERNAME', 'sanraltipoffs@qyt.co.za'),
                'password' => env('IMAP_SANRAL_PASSWORD', ''),
                'folder' => 'INBOX',
                'mark_as_seen' => true,
                'is_active' => true,
            ],
        );

        $this->seedSanralRules($sanral, $sasolConfig);

        $this->command->info('EmailMailboxSeeder: seeded RA Support and Sanral mailboxes.');
    }

    private function seedRaSupportRules(EmailMailbox $mailbox, ?TelegramConfig $sasol, ?TelegramConfig $support): void
    {
        // Rule 1 — SLA Warning (highest priority)
        $rule = $this->createRule($mailbox, [
            'name' => 'SLA Warning',
            'priority' => 0,
            'subject_contains' => 'SLA Warning',
            'from_contains' => 'zenzele@sasol.com',
            'match_mode' => 'all',
            'telegram_config_id' => $sasol?->id,
            'header_text' => 'Hard Barrier and Resource Allocation',
            'message_template' => "*{subject}*\n*Ticket Logged:* {ticket_logged}\n*Created:* {created}\n*Summary:* {summary}\n*Description:* {description}\n*Status:* {status}\n*Escalations:* {escalations}\n*Expedite:* {expedite}",
        ]);
        $this->addXpathField($rule, 'ticket_logged', "//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'ticket logged')]/following-sibling::td[1]");
        $this->addXpathField($rule, 'created', "//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'created')]/following-sibling::td[1]");
        $this->addXpathField($rule, 'summary', "//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'summary')]/following-sibling::td[1]");
        $this->addXpathField($rule, 'description', "//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'description')]/following-sibling::td[1]", 4000);
        $this->addXpathField($rule, 'status', "//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'status:')]/following-sibling::td[1]");
        $this->addXpathField($rule, 'escalations', "//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'escalations:')]/following-sibling::td[1]");
        $this->addXpathField($rule, 'expedite', "//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'expedite:')]/following-sibling::td[1]");

        // Rule 2 — New Ticket Assigned
        $rule = $this->createRule($mailbox, [
            'name' => 'New Ticket Assigned',
            'priority' => 1,
            'subject_contains' => 'Action Required | New Ticket Assigned',
            'from_contains' => 'sasol.com',
            'match_mode' => 'all',
            'telegram_config_id' => $sasol?->id,
            'header_text' => 'Hard Barrier and Resource Allocation',
            'message_template' => "*{subject}*\n*Ticket Logged:* {ticket_logged}\n*Summary:* {summary}\n*Description:* {description}",
        ]);
        $this->addXpathField($rule, 'ticket_logged', "//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'ticket logged')]/following-sibling::td[1]");
        $this->addXpathField($rule, 'summary', "//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'summary:')]/following-sibling::td[1]");
        $this->addXpathField($rule, 'description', "//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'description:')]/following-sibling::td[1]", 4000);

        // Rule 3 — Request Approval
        $rule = $this->createRule($mailbox, [
            'name' => 'Request Approval',
            'priority' => 2,
            'subject_contains' => 'Action Required | Request approval',
            'from_contains' => 'sasol.com',
            'match_mode' => 'all',
            'telegram_config_id' => $sasol?->id,
            'header_text' => 'Hard Barrier and Resource Allocation',
            'message_template' => "*{subject}*\n*Task ID:* {task_id}\n*Summary:* {summary}\n*Description:* {description}\n*Link:* {link}",
        ]);
        $this->addRegexField($rule, 'task_id', 'text_body', '/Task ID:\s*(\d+)/i');
        $this->addRegexField($rule, 'summary', 'text_body', '/Summary:\s*(.+)/i');
        $this->addRegexField($rule, 'description', 'text_body', '/Description:\s*([\s\S]*?)(?:\n\S+:|$)/i');
        $this->addField($rule, 'link', 'html_body', 'first_link', null);

        // Rule 4 — Priority Upgraded
        $rule = $this->createRule($mailbox, [
            'name' => 'Priority Upgraded',
            'priority' => 3,
            'subject_contains' => 'Priority Upgraded',
            'from_contains' => 'sasol.com',
            'match_mode' => 'all',
            'telegram_config_id' => $sasol?->id,
            'header_text' => 'Hard Barrier and Resource Allocation',
            'message_template' => "*{subject}*\n*Created:* {created}\n*Summary:* {summary}\n*Description:* {description}\n*Status:* {status}",
        ]);
        $this->addRegexField($rule, 'created', 'text_body', '/Created:\s*(\d+)/i');
        $this->addRegexField($rule, 'summary', 'text_body', '/Summary:\s*(.+)/i');
        $this->addRegexField($rule, 'description', 'text_body', '/Description:\s*([\s\S]*?)(?:\n\S+:|$)/i');
        $this->addRegexField($rule, 'status', 'text_body', '/Status:\s*(.+)/i');

        // Rule 5 — Ticket Resolved
        $rule = $this->createRule($mailbox, [
            'name' => 'Ticket Resolved',
            'priority' => 4,
            'subject_contains' => 'has been Resolved',
            'from_contains' => 'zenzele@sasol.com',
            'match_mode' => 'all',
            'telegram_config_id' => $sasol?->id,
            'header_text' => 'Hard Barrier and Resource Allocation',
            'message_template' => "*{subject}*\n*Ticket Created:* {ticket_created}\n*Summary:* {summary}\n*Status:* {status}",
        ]);
        $this->addXpathField($rule, 'ticket_created', "//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'ticket created')]/following-sibling::td[1]");
        $this->addXpathField($rule, 'summary', "//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'summary and description')]/following-sibling::td[1]", 4000);
        $this->addXpathField($rule, 'status', "//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'status:')]/following-sibling::td[1]");

        // Rule 6 — New Ticket Opened (Consulteaze)
        $rule = $this->createRule($mailbox, [
            'name' => 'New Ticket Opened',
            'priority' => 5,
            'subject_contains' => 'New Ticket Opened',
            'from_contains' => 'consulteaze.com',
            'match_mode' => 'any',
            'telegram_config_id' => $support?->id,
            'header_text' => 'New Support Ticket',
            'message_template' => "*{subject}*\n*Message:* {ticket_message}\n*Ticket URL:* {ticket_url}",
        ]);
        $this->addRegexField($rule, 'ticket_message', 'html_body', '/A request for support has been created and assigned\s+#\d+\.\s+Please follow-up as soon as possible/i');
        $this->addRegexField($rule, 'ticket_url', 'text_body', '/Open Ticket Now:\s*(https?:\/\/[^\s]+)/i');
    }

    private function seedSanralRules(EmailMailbox $mailbox, ?TelegramConfig $sanral): void
    {
        // Single catch-all rule — forward subject + sender to Telegram
        $this->createRule($mailbox, [
            'name' => 'Forward All',
            'priority' => 0,
            'subject_contains' => null,
            'from_contains' => null,
            'match_mode' => 'all',
            'telegram_config_id' => $sanral?->id,
            'header_text' => 'New Email Received',
            'message_template' => "*{subject}*\n*From:* {from_name}",
        ]);
    }

    private function createRule(EmailMailbox $mailbox, array $data): EmailRoutingRule
    {
        return EmailRoutingRule::firstOrCreate(
            ['email_mailbox_id' => $mailbox->id, 'name' => $data['name']],
            array_merge(['stop_processing' => true, 'is_active' => true], $data),
        );
    }

    private function addXpathField(EmailRoutingRule $rule, string $fieldName, string $pattern, ?int $maxLength = null): void
    {
        $this->addField($rule, $fieldName, 'html_body', 'xpath', $pattern, $maxLength);
    }

    private function addRegexField(EmailRoutingRule $rule, string $fieldName, string $source, string $pattern): void
    {
        $this->addField($rule, $fieldName, $source, 'regex', $pattern);
    }

    private function addField(
        EmailRoutingRule $rule,
        string $fieldName,
        string $source,
        string $extractionType,
        ?string $pattern,
        ?int $maxLength = null,
    ): void {
        $rule->fieldExtractions()->firstOrCreate(
            ['email_routing_rule_id' => $rule->id, 'field_name' => $fieldName],
            [
                'source' => $source,
                'extraction_type' => $extractionType,
                'pattern' => $pattern,
                'max_length' => $maxLength,
                'fallback' => 'N/A',
                'priority' => 0,
            ],
        );
    }
}
