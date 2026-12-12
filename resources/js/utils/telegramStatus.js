// How a Telegram send ended (TelegramActivity::STATUSES), in words and as an AppBadge tone.
const STATUSES = {
    sent: { label: 'Sent', tone: 'ok', hint: 'Telegram accepted the message.' },
    failed: { label: 'Failed', tone: 'error', hint: 'Telegram did not accept the message.' },
    held: { label: 'Held', tone: 'warning', hint: 'Not sent: Telegram was paused in Settings.' },
};

export const telegramStatus = (status) => STATUSES[status] ?? { label: status ?? 'Unknown', tone: 'neutral', hint: '' };
