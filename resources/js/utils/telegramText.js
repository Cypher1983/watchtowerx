// Formatting characters MarkdownV2 uses unescaped; a backslash before one makes it literal.
const MARKERS = new Set(['*', '_', '~', '`', '|']);

// A line drawn only with box-drawing or dash characters, used as a rule in alerts.
const RULE_LINE = /^[\s─-╿—―-]*$/u;

/**
 * Turns a Telegram message as it was sent (MarkdownV2, as TelegramService
 * stores it) into plain text for reading on a page: escapes resolved, bold,
 * italic, strike, spoiler and code markers dropped, links reduced to their
 * text, quote markers and rule lines removed.
 *
 * @param {string|null} text
 * @returns {string}
 */
export function plainTelegramText(text) {
    if (!text) return '';

    const lines = String(text).split('\n').map((line) => {
        // Quote (">") and expandable quote ("**>") markers start a line.
        const body = line.replace(/^(\*\*)?>/, '');
        let out = '';

        for (let i = 0; i < body.length; i++) {
            const char = body[i];

            if (char === '\\' && i + 1 < body.length) {
                out += body[++i];
            } else if (char === '[') {
                // Link text follows; the "](url)" after it is dropped below.
            } else if (char === ']') {
                // End of link text; skip its "(url)".
                if (body[i + 1] === '(') {
                    const close = body.indexOf(')', i + 2);
                    i = close === -1 ? body.length : close;
                } else if (body[i + 1] && !/\s/.test(body[i + 1])) {
                    // "[text]https://…" from senders that skip the brackets: keep them apart.
                    out += ' ';
                }
            } else if (!MARKERS.has(char)) {
                out += char;
            }
        }

        return out.trimEnd();
    });

    return lines
        .filter((line) => line === '' || !RULE_LINE.test(line))
        .join('\n')
        .replace(/\n{3,}/g, '\n\n')
        .trim();
}
