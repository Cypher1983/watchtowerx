<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\EmailMailbox;
use App\Models\EmailRoutingRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmailRoutingRulesController extends Controller
{
    public function store(Request $request, EmailMailbox $emailMailbox): RedirectResponse
    {
        $this->authorize('create', EmailRoutingRule::class);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'priority' => 'integer|min:0',
            'subject_contains' => 'nullable|string|max:500',
            'subject_regex' => 'nullable|string|max:500',
            'from_contains' => 'nullable|string|max:500',
            'from_regex' => 'nullable|string|max:500',
            'match_mode' => 'in:all,any',
            'telegram_config_id' => 'nullable|exists:telegram_configs,id',
            'header_text' => 'nullable|string|max:255',
            'message_template' => 'required|string',
            'stop_processing' => 'boolean',
            'is_active' => 'boolean',
            'disable_link_preview' => 'boolean',
            'field_extractions' => 'nullable|array',
            'field_extractions.*.field_name' => 'required|string|max:100',
            'field_extractions.*.source' => 'required|in:html_body,text_body,subject,from_email,headers',
            'field_extractions.*.extraction_type' => 'required|in:xpath,regex,css_selector,full_text,first_link',
            'field_extractions.*.pattern' => 'nullable|string',
            'field_extractions.*.attribute' => 'nullable|string|max:100',
            'field_extractions.*.max_length' => 'nullable|integer|min:1|max:65535',
            'field_extractions.*.fallback' => 'nullable|string|max:255',
            'field_extractions.*.priority' => 'integer|min:0',
        ]);

        DB::transaction(function () use ($emailMailbox, $validated) {
            $rule = $emailMailbox->routingRules()->create(collect($validated)->except('field_extractions')->toArray());

            foreach ($validated['field_extractions'] ?? [] as $fe) {
                $rule->fieldExtractions()->create($fe);
            }
        });

        return redirect()->route('settings.email-mailboxes.edit', $emailMailbox)
            ->with('success', 'Routing rule created.');
    }

    public function update(Request $request, EmailMailbox $emailMailbox, EmailRoutingRule $rule): RedirectResponse
    {
        $this->ensureRuleBelongsTo($rule, $emailMailbox);
        $this->authorize('update', $rule);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'priority' => 'integer|min:0',
            'subject_contains' => 'nullable|string|max:500',
            'subject_regex' => 'nullable|string|max:500',
            'from_contains' => 'nullable|string|max:500',
            'from_regex' => 'nullable|string|max:500',
            'match_mode' => 'in:all,any',
            'telegram_config_id' => 'nullable|exists:telegram_configs,id',
            'header_text' => 'nullable|string|max:255',
            'message_template' => 'required|string',
            'stop_processing' => 'boolean',
            'is_active' => 'boolean',
            'disable_link_preview' => 'boolean',
            'field_extractions' => 'nullable|array',
            'field_extractions.*.id' => 'nullable|integer',
            'field_extractions.*.field_name' => 'required|string|max:100',
            'field_extractions.*.source' => 'required|in:html_body,text_body,subject,from_email,headers',
            'field_extractions.*.extraction_type' => 'required|in:xpath,regex,css_selector,full_text,first_link',
            'field_extractions.*.pattern' => 'nullable|string',
            'field_extractions.*.attribute' => 'nullable|string|max:100',
            'field_extractions.*.max_length' => 'nullable|integer|min:1|max:65535',
            'field_extractions.*.fallback' => 'nullable|string|max:255',
            'field_extractions.*.priority' => 'integer|min:0',
        ]);

        DB::transaction(function () use ($rule, $validated) {
            $rule->update(collect($validated)->except('field_extractions')->toArray());

            // Sync field extractions: delete removed ones, upsert the rest
            $incomingIds = collect($validated['field_extractions'] ?? [])
                ->pluck('id')
                ->filter()
                ->values();

            $rule->fieldExtractions()->whereNotIn('id', $incomingIds)->delete();

            foreach ($validated['field_extractions'] ?? [] as $fe) {
                if (! empty($fe['id'])) {
                    // Scoped to this rule: an id from another rule must not be editable here.
                    $rule->fieldExtractions()->whereKey($fe['id'])->update(collect($fe)->except('id')->toArray());
                } else {
                    $rule->fieldExtractions()->create($fe);
                }
            }
        });

        return redirect()->route('settings.email-mailboxes.edit', $emailMailbox)
            ->with('success', 'Routing rule updated.');
    }

    public function destroy(EmailMailbox $emailMailbox, EmailRoutingRule $rule): RedirectResponse
    {
        $this->ensureRuleBelongsTo($rule, $emailMailbox);
        $this->authorize('delete', $rule);

        $rule->delete(); // cascades to email_field_extractions via DB constraint

        return redirect()->route('settings.email-mailboxes.edit', $emailMailbox)
            ->with('success', 'Routing rule deleted.');
    }

    public function reorder(Request $request, EmailMailbox $emailMailbox): RedirectResponse
    {
        $this->authorize('update', EmailRoutingRule::class);

        $validated = $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'integer',
        ]);

        DB::transaction(function () use ($emailMailbox, $validated) {
            foreach ($validated['ids'] as $priority => $id) {
                EmailRoutingRule::where('id', $id)
                    ->where('email_mailbox_id', $emailMailbox->id)
                    ->update(['priority' => $priority]);
            }
        });

        return redirect()->back()->with('success', 'Rules reordered.');
    }

    /** A rule is only reachable through the mailbox it belongs to. */
    private function ensureRuleBelongsTo(EmailRoutingRule $rule, EmailMailbox $emailMailbox): void
    {
        abort_unless((int) $rule->email_mailbox_id === (int) $emailMailbox->id, 404);
    }
}
