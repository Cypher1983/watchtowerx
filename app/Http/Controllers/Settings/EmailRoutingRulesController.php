<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\EmailRoutingRuleRequest;
use App\Models\EmailMailbox;
use App\Models\EmailRoutingRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmailRoutingRulesController extends Controller
{
    public function store(EmailRoutingRuleRequest $request, EmailMailbox $emailMailbox): RedirectResponse
    {
        $this->authorize('create', EmailRoutingRule::class);

        $validated = $request->validated();

        DB::transaction(function () use ($emailMailbox, $validated) {
            $rule = $emailMailbox->routingRules()->create(collect($validated)->except('field_extractions')->toArray());

            foreach ($validated['field_extractions'] ?? [] as $fe) {
                $rule->fieldExtractions()->create($fe);
            }
        });

        return redirect()->route('settings.email-mailboxes.edit', $emailMailbox)
            ->with('success', 'Routing rule created.');
    }

    public function update(EmailRoutingRuleRequest $request, EmailMailbox $emailMailbox, EmailRoutingRule $rule): RedirectResponse
    {
        $this->ensureRuleBelongsTo($rule, $emailMailbox);
        $this->authorize('update', $rule);

        $validated = $request->validated();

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
        // Reordering edits the mailbox's rules; the rule policy needs a single rule.
        $this->authorize('update', $emailMailbox);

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
