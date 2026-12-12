const MS_PER_DAY = 24 * 60 * 60 * 1000;

/**
 * Splits a newest-first list into one group per calendar day, labelled
 * "Today · 12 Dec 2026", "Yesterday · 11 Dec 2026" or the date itself.
 *
 * @param {Array} items                      newest first
 * @param {(item) => *} dateOf               the item's date (anything formatDate reads)
 * @param {(date) => string} formatDate      useDateTime()'s formatDate, so days follow the app timezone
 * @returns {Array<{key: string, label: string, items: Array}>}
 */
export function groupByDay(items, dateOf, formatDate) {
    const today = formatDate(new Date());
    const yesterday = formatDate(new Date(Date.now() - MS_PER_DAY));
    const groups = [];

    for (const item of items) {
        const key = formatDate(dateOf(item));
        let group = groups.at(-1);
        if (!group || group.key !== key) {
            const label = key === today ? `Today · ${key}` : key === yesterday ? `Yesterday · ${key}` : key;
            group = { key, label, items: [] };
            groups.push(group);
        }
        group.items.push(item);
    }

    return groups;
}
