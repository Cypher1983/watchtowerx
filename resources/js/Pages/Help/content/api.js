// API reference shown on the Help page. Mirrors routes/api.php and the controllers in
// app/Http/Controllers/Api; update both together.
export const apiIntro = [
    'Every request below goes to your WatchTowerX address, for example https://watchtowerx.example.com/api/v1/systems/status, and must send a token as a bearer header and ask for JSON.',
    'Make a token on your Profile (API tokens): choose only the abilities the job needs and a lifetime. The secret is shown once, so store it in your pipeline\'s secrets.',
    'A token acts as you: it can only reach systems your own role may view or manage, whatever its abilities say.',
];

export const apiAbilities = [
    { name: 'systems:status', text: 'Read the up/down state of the systems you may view (used by Resolv).' },
    { name: 'maintenance:write', text: 'Start and end maintenance windows on systems you may manage maintenance for (deploy pipelines).' },
];

export const apiEndpoints = [
    {
        method: 'GET',
        path: '/api/v1/systems/status',
        ability: 'systems:status',
        text: 'The up/down state of every active site linked to a Resolv application. Narrow it with ?application=slug-a,slug-b. It never reveals URLs, addresses, servers or ISPs.',
        example: `curl -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \\
  "https://watchtowerx.example.com/api/v1/systems/status?application=customer-portal"`,
        response: `{
  "data": [
    {
      "application": "customer-portal",
      "name": "Customer portal",
      "state": "down",
      "down_since": "2026-12-22T09:14:00+02:00",
      "acknowledged": true,
      "in_maintenance": false,
      "http_online": false,
      "beacon_online": true,
      "last_checked_at": "2026-12-22T09:20:00+02:00",
      "uptime_30d": 99.84
    }
  ],
  "generated_at": "2026-12-22T09:20:12+02:00"
}`,
        notes: 'state is up, down, maintenance or unknown (never checked yet).',
    },
    {
        method: 'POST',
        path: '/api/v1/systems/{system}/maintenance',
        ability: 'maintenance:write',
        text: 'Open a maintenance window from now, or extend a running one (it is never shortened or weakened). minutes is required, 1 to 120. suppress_status_flips also hides up/down flips. {system} is the site\'s id, the number in its address.',
        example: `curl -X POST -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \\
  -d minutes=30 -d suppress_status_flips=true \\
  https://watchtowerx.example.com/api/v1/systems/42/maintenance`,
        response: `{
  "data": {
    "system_id": 42,
    "in_maintenance": true,
    "starts_at": "2026-12-22T10:00:00+02:00",
    "ends_at": "2026-12-22T10:30:00+02:00",
    "suppress_alerts": true,
    "suppress_status_flips": true
  }
}`,
        notes: 'The cap means a pipeline that dies halfway mutes the site for two hours at most.',
    },
    {
        method: 'DELETE',
        path: '/api/v1/systems/{system}/maintenance',
        ability: 'maintenance:write',
        text: 'End a running window now. A window scheduled for later is left in place. The answer has the same shape as above, with in_maintenance false once it has ended.',
        example: `curl -X DELETE -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \\
  https://watchtowerx.example.com/api/v1/systems/42/maintenance`,
    },
    {
        method: 'GET',
        path: '/api/user',
        ability: 'any token',
        text: 'Who the token belongs to, with that person\'s roles and permissions. Handy for checking that a token works.',
        example: `curl -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \\
  https://watchtowerx.example.com/api/user`,
    },
    {
        method: 'POST',
        path: '/api/tokens',
        ability: 'full-access token',
        text: 'Create another token. name is required; abilities (a list) limits it, and leaving it out makes a full-access token. The secret comes back once, in data.token. The Profile page is the easier way to make scoped tokens.',
        example: `curl -X POST -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \\
  -d name=deploy -d "abilities[]=maintenance:write" \\
  https://watchtowerx.example.com/api/tokens`,
    },
    {
        method: 'GET',
        path: '/api/tokens',
        ability: 'any token',
        text: 'List your tokens (names and abilities, never the secrets).',
    },
    {
        method: 'DELETE',
        path: '/api/tokens/{token}',
        ability: 'any token',
        text: 'Revoke one of your tokens by its id.',
    },
    {
        method: 'GET',
        path: '/api/health',
        ability: 'none',
        text: 'Answers {"status":"ok"} while the web app is up. For a simple outside uptime check.',
    },
    {
        method: 'GET',
        path: '/api/health/self',
        ability: 'none',
        text: 'Answers 200, or 503 when the scheduler or the queue worker has stopped beating. Returns states only (ok or stale), no counts, so it is safe for an outside uptime monitor. Limited to 60 requests a minute.',
        response: `{ "status": "ok", "scheduler": "ok", "queue": "ok" }`,
    },
];

export const apiErrors = [
    { code: '401', text: 'No token, a wrong one, or an expired or revoked one.' },
    { code: '403', text: 'The token lacks the ability the endpoint needs, or you may not view or manage that site.' },
    { code: '404', text: 'No such site id.' },
    { code: '422', text: 'A value failed validation; the answer lists which field and why.' },
    { code: '429', text: 'Too many requests; wait and retry.' },
];

export const apiPipeline = `# before the deploy
curl -fsS -X POST -H "Authorization: Bearer $WTX_TOKEN" -H "Accept: application/json" \\
  -d minutes=20 https://watchtowerx.example.com/api/v1/systems/$WTX_SITE_ID/maintenance

./deploy.sh

# after the deploy (also safe to run when the deploy failed)
curl -fsS -X DELETE -H "Authorization: Bearer $WTX_TOKEN" -H "Accept: application/json" \\
  https://watchtowerx.example.com/api/v1/systems/$WTX_SITE_ID/maintenance`;

export const beaconNote = 'The BeaconX agent does not use these tokens: it posts its report to /v1/report (no /api prefix) with the site\'s own token in an X-Beacon-Token header, up to 60 times a minute per token. See the BeaconX guide.';
