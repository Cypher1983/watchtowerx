<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

/**
 * A site's extra CCs on its ISP outage emails (isp_cc_emails), sent by the
 * form as one comma-, semicolon- or newline-separated string.
 */
trait ValidatesIspCcEmails
{
    /** Most extra addresses one site's outage email may copy. */
    private const MAX_ISP_CC_EMAILS = 10;

    /**
     * @return array<string, string>
     */
    protected function ispCcEmailRules(): array
    {
        return [
            'isp_cc_emails' => 'sometimes|nullable|array|max:'.self::MAX_ISP_CC_EMAILS,
            'isp_cc_emails.*' => 'email|max:255|distinct:ignore_case',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function ispCcEmailMessages(): array
    {
        return [
            'isp_cc_emails.max' => 'No more than '.self::MAX_ISP_CC_EMAILS.' CC addresses.',
            'isp_cc_emails.*.email' => '":input" is not a valid email address.',
            'isp_cc_emails.*.distinct' => '":input" is listed more than once.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $cc = $this->input('isp_cc_emails');

        if (is_string($cc)) {
            $cc = preg_split('/[\s,;]+/', $cc, -1, PREG_SPLIT_NO_EMPTY);
        }

        if (is_array($cc)) {
            $this->merge(['isp_cc_emails' => $cc === [] ? null : array_values($cc)]);
        }
    }
}
