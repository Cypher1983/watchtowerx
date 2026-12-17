<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;

/**
 * Whether a site's outage looks like the ISP's, from its two signals: the
 * HTTP checks reach the site from outside, the BeaconX agent reports out from
 * the server. Both gone quiet points at the connection; one still working
 * means the network gets through, so probably not the ISP. Null when the
 * site is not down or has no agent to compare with.
 */
class IspCauseHint
{
    /** HTTP failing and the agent silent: likely the connection. */
    public const CONNECTIVITY = 'connectivity';

    /** One signal still gets through: probably the app or the server. */
    public const NOT_ISP = 'not_isp';

    private const TEXTS = [
        self::CONNECTIVITY => 'Likely the ISP: the site does not answer and its BeaconX agent has gone silent too, so the connection may be down.',
        self::NOT_ISP => 'Probably not the ISP: one signal still gets through the network, so look at the app or the server first.',
    ];

    /**
     * @return array{kind: string, text: string}|null
     */
    public function for(MonitoredSystem $site): ?array
    {
        $kind = $this->kindFor($site);

        return $kind === null ? null : ['kind' => $kind, 'text' => self::TEXTS[$kind]];
    }

    public function kindFor(MonitoredSystem $site): ?string
    {
        // Null means the signal is not monitored, so there is nothing to compare.
        if ($site->http_online === null || $site->beacon_online === null) {
            return null;
        }

        return match (true) {
            $site->http_online === false && $site->beacon_online === false => self::CONNECTIVITY,
            $site->http_online === false || $site->beacon_online === false => self::NOT_ISP,
            default => null,
        };
    }

    /**
     * For an email about several sites: likely the ISP only when every site
     * says so, probably not when any one still gets through.
     *
     * @param  iterable<MonitoredSystem>  $sites
     * @return array{kind: string, text: string}|null
     */
    public function forSites(iterable $sites): ?array
    {
        $kinds = [];

        foreach ($sites as $site) {
            $kinds[] = $this->kindFor($site);
        }

        $kind = match (true) {
            in_array(self::NOT_ISP, $kinds, true) => self::NOT_ISP,
            $kinds !== [] && ! in_array(null, $kinds, true) => self::CONNECTIVITY,
            default => null,
        };

        return $kind === null ? null : ['kind' => $kind, 'text' => self::TEXTS[$kind]];
    }
}
