<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\EmailMailbox;
use App\Rules\PublicHost;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Creating or updating an IMAP mailbox. Authorizes through EmailMailboxPolicy
 * before validating. Credentials are required on create and optional on update
 * (left unchanged when omitted).
 */
class EmailMailboxRequest extends FormRequest
{
    /**
     * Standard IMAP (STARTTLS) and IMAPS ports. Allowing any port let the
     * connection test probe arbitrary services.
     */
    public const IMAP_PORTS = [143, 993];

    public function authorize(): bool
    {
        $mailbox = $this->mailbox();

        return $mailbox === null
            ? $this->user()->can('create', EmailMailbox::class)
            : $this->user()->can('update', $mailbox);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = $this->mailbox() === null;

        return [
            'name' => 'required|string|max:255',
            'host' => ['required', 'string', 'max:255', new PublicHost],
            'port' => ['required', 'integer', Rule::in(self::IMAP_PORTS)],
            'encryption' => 'required|in:ssl,tls,none',
            'folder' => 'required|string|max:255',
            'mark_as_seen' => 'boolean',
            'is_active' => 'boolean',
            'username' => $creating ? 'required|string|max:500' : 'sometimes|string|max:500',
            'password' => $creating ? 'required|string|max:500' : 'sometimes|nullable|string|max:500',
        ];
    }

    /**
     * The validated input to save; on update, empty credentials are left out so
     * the stored ones are kept.
     *
     * @return array<string, mixed>
     */
    public function attributesToSave(): array
    {
        $validated = $this->validated();

        if ($this->mailbox() !== null) {
            foreach (['password', 'username'] as $credential) {
                if (empty($validated[$credential])) {
                    unset($validated[$credential]);
                }
            }
        }

        return $validated;
    }

    private function mailbox(): ?EmailMailbox
    {
        $mailbox = $this->route('emailMailbox');

        return $mailbox instanceof EmailMailbox ? $mailbox : null;
    }
}
