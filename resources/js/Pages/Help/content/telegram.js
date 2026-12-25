// Sample Telegram messages for the Help page, written from the real message classes
// (SiteAlertMessage, DailyDigestMessage, SecurityFindingAlertMessage, TelegramCommandHandler).
// The names, addresses and times are made up.
export const telegramIntro =
    'These are examples of what the WatchTowerX bot posts. Alerts for one outage stay in one thread: the down alert, quiet reminders as replies, and a recovery that edits the first message. Quiet hours make an alert arrive without a sound; a first down alert is the only one that rings.';

const DOWN_POST = [
    '🚨 *Customer portal is DOWN · 3 min*',
    'https://portal.example.com',
    '*Cause:* HTTP 502 Bad Gateway',
    '*Server:* web-01 · *ISP:* Fibrenet',
    '*Down since:* 23 Dec 09:14 SAST',
    '_The site answered with a server error: check the application logs._',
    '[Open in WatchTowerX](#) · [Ticket RSV-1042](#) · [📧 Email Fibrenet](#)',
];

export const telegramMockups = [
    {
        id: 'site-down',
        title: 'A site goes down',
        text: 'The first line says what happened and for how long. Then the cause, where it runs, when it started and a hint for the error type. Acknowledge tells the team you are on it; Mute 1 h silences the site for an hour. The Email button shows when the ISP has an address and its policy is ask.',
        messages: [{ from: 'bot', lines: DOWN_POST, buttons: ['👀 Acknowledge', '🔕 Mute 1 h', '📧 Email Fibrenet'] }],
    },
    {
        id: 'site-reminder-recovery',
        title: 'Reminder and recovery in one thread',
        text: 'While the site stays down, reminders are short replies under the first alert. When it is back, the first alert is edited: the title becomes a green tick with how long it was down, and the buttons go.',
        messages: [
            { from: 'bot', lines: DOWN_POST.map((line, i) => (i === 0 ? '✅ *Customer portal recovered · down 31 min*' : line)), edited: true },
            { from: 'bot', reply: '🚨 Customer portal is DOWN · 3 min', lines: ['⏰ *Still DOWN · 15 min*', '*Cause:* HTTP 502 Bad Gateway'] },
            {
                from: 'bot',
                reply: '✅ Customer portal recovered · down 31 min',
                lines: ['✅ *Customer portal is back UP · down 31 min*', 'https://portal.example.com', '*Response:* HTTP 200 in 412 ms', '*Down:* 09:14 SAST to 09:45 SAST (31 min)', '[Open in WatchTowerX](#)'],
            },
        ],
    },
    {
        id: 'server-down',
        title: 'Several sites on one server',
        text: 'When sites on the same server go down together, one combined alert lists them. Each recovered site is ticked as it comes back, and once the last is up the title says all sites recovered. One email per ISP covers its sites.',
        messages: [
            {
                from: 'bot',
                lines: [
                    '🚨 *web-01: both sites DOWN · 4 min*',
                    '• [Customer portal](#) · HTTP 502 Bad Gateway',
                    '• [Shop](#) · Connection timed out',
                    '*Down since:* 23 Dec 09:14 SAST',
                    '[Open web-01](#) · [📧 Email Fibrenet](#)',
                ],
                buttons: ['👀 Acknowledge', '🔕 Mute 1 h'],
            },
        ],
    },
    {
        id: 'daily-digest',
        title: 'The daily digest',
        text: 'Sent each morning without a sound, to the monitoring channel or the one chosen in Settings, Telegram. Sections appear only when there is something to say; with nothing to report it is one All quiet line. Each section is cut to ten lines.',
        messages: [
            {
                from: 'bot',
                lines: [
                    '> ☀️ *Daily digest* · Wed 23 Dec',
                    '🔴 *Down now (1)*',
                    '• [Shop](#) · down 2 h · not acknowledged',
                    '📉 *Outages, last 24 h*: 3 on 2 sites',
                    '• [Customer portal](#) × 2',
                    '• [Shop](#) × 1',
                    '⏳ *Expiring soon*',
                    '• Customer portal certificate expires in 7 days',
                    '🛡️ *Security*: 1 critical, 2 high open · [overview](#)',
                    '🔴 [web-01](#): Debug mode is on in production',
                    '24 sites monitored · [Open the dashboard](#)',
                ],
            },
        ],
    },
    {
        id: 'security',
        title: 'A new security finding',
        text: 'High and critical findings, and a pending reboot, are sent once to the monitoring channel (or the one chosen in Settings, Telegram), worst first, with the site or server linked. Turning this on in Settings starts from a clean slate: findings already open are not sent.',
        messages: [
            {
                from: 'bot',
                lines: [
                    '> 🛡️ *2 new security findings*',
                    '🔴 *Critical* · [Customer portal](#)',
                    'Debug mode is on in production',
                    '🟠 *High* · [web-01](#)',
                    'Pending security updates for the operating system',
                    '[Open the security overview](#)',
                ],
            },
        ],
    },
    {
        id: 'bot-commands',
        title: 'Ask the bot',
        text: 'Send /status, /down or /help in a private chat or a group the bot is in. You must have linked your Telegram account on your profile and be allowed to view sites; /help works for anyone.',
        messages: [
            { from: 'user', lines: ['/status'] },
            { from: 'bot', lines: ['📊 *WatchTowerX status*', '*Down:* 1 of 24', '• [Shop](#) · 2 h · 👀 Ann', '*In maintenance:* 1', '[Open the dashboard](#)'] },
            { from: 'user', lines: ['/down'] },
            { from: 'bot', lines: ['🚨 *1 site down*', '• [Shop](#) · 2 h · 👀 Ann · Connection timed out'] },
            { from: 'user', lines: ['/help'] },
            { from: 'bot', lines: ['Commands:', '/status · How many sites are down, and which', '/down · Every site down now, with the cause', '/help · What this bot can do'] },
        ],
    },
];
