import { ref, watch } from 'vue';

// One switch for every page, remembered in this browser.
const STORAGE_KEY = 'watchtowerx.groupByServer';

const read = () => {
    try {
        return window.localStorage.getItem(STORAGE_KEY) === '1';
    } catch {
        return false;
    }
};

const grouped = ref(typeof window === 'undefined' ? false : read());

watch(grouped, (value) => {
    try {
        window.localStorage.setItem(STORAGE_KEY, value ? '1' : '0');
    } catch {
        // Private mode or storage full: the switch still works for this page.
    }
});

/**
 * Items split by the server they run on: [{ key, server, items }], servers by
 * name, then those without one ("No server"). Items keep their order.
 *
 * @param {Array} items
 * @param {(item: object) => ({ id: number, name: string } | null | undefined)} serverOf
 */
export function groupByServer(items, serverOf) {
    const groups = new Map();

    for (const item of items) {
        const server = serverOf(item) ?? null;
        const key = server ? `server-${server.id}` : 'none';
        if (!groups.has(key)) groups.set(key, { key, server, items: [] });
        groups.get(key).items.push(item);
    }

    return [...groups.values()].sort((a, b) => {
        if (!a.server) return 1;
        if (!b.server) return -1;
        return a.server.name.localeCompare(b.server.name, undefined, { sensitivity: 'base', numeric: true });
    });
}

/** The shared "Group by server" switch, and groupByServer(). */
export function useGroupByServer() {
    return { grouped, groupByServer };
}
