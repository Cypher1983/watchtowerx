<script setup>
import { computed } from 'vue';

// A Telegram chat drawn from static sample text, for the Help page. It shows no real
// data and sends nothing. Message lines use the same markers the bot sends:
// *bold*, _italic_ and [label](url). Lines starting with "> " are the banner of
// digests, and a message may carry a `reply` quote, a `note` under it and `buttons`.
const props = defineProps({
    title: { type: String, required: true },
    caption: { type: String, default: '' },
    messages: { type: Array, required: true },
});

const TOKEN = /(\*[^*]+\*|_[^_]+_|\[[^\]]+\]\([^)]+\))/;

function segments(line) {
    return line
        .split(TOKEN)
        .filter(Boolean)
        .map((part) => {
            if (part.startsWith('*')) return { text: part.slice(1, -1), bold: true };
            if (part.startsWith('_')) return { text: part.slice(1, -1), italic: true };
            if (part.startsWith('[')) return { text: part.slice(1, part.indexOf(']')), link: true };
            return { text: part };
        });
}

const rows = computed(() =>
    props.messages.map((message) => ({
        ...message,
        parsed: message.lines.map((line) =>
            line.startsWith('> ')
                ? { banner: true, parts: segments(line.slice(2)) }
                : { banner: false, parts: segments(line) },
        ),
    })),
);
</script>

<template>
    <figure class="mt-4 max-w-md">
        <div class="rounded-lg border border-theme-primary bg-theme-primary p-3" role="img" :aria-label="`Mockup of Telegram: ${title}`">
            <p class="mb-2 text-center text-xs text-muted">WatchTowerX bot</p>
            <div class="space-y-2">
                <div
                    v-for="(message, index) in rows"
                    :key="index"
                    class="max-w-[92%] rounded-lg px-3 py-2 text-sm"
                    :class="message.from === 'user' ? 'ml-auto bg-blue-600 text-white' : 'bg-theme-secondary text-light'"
                >
                    <p v-if="message.reply" class="mb-1 border-l-2 border-blue-400 pl-2 text-xs text-muted">{{ message.reply }}</p>
                    <p
                        v-for="(line, lineIndex) in message.parsed"
                        :key="lineIndex"
                        :class="line.banner ? 'text-center text-xs uppercase tracking-wide text-muted' : ''"
                    >
                        <template v-for="(part, partIndex) in line.parts" :key="partIndex">
                            <strong v-if="part.bold">{{ part.text }}</strong>
                            <em v-else-if="part.italic">{{ part.text }}</em>
                            <span v-else-if="part.link" class="text-blue-400 underline">{{ part.text }}</span>
                            <template v-else>{{ part.text }}</template>
                        </template>
                    </p>
                    <p v-if="message.edited" class="mt-1 text-right text-[10px] text-muted">edited</p>
                    <div v-if="message.buttons" class="mt-2 flex gap-1">
                        <span
                            v-for="button in message.buttons"
                            :key="button"
                            class="flex-1 rounded bg-black/20 px-2 py-1 text-center text-xs"
                        >{{ button }}</span>
                    </div>
                </div>
            </div>
        </div>
        <figcaption v-if="caption" class="mt-1 text-sm text-muted">{{ caption }}</figcaption>
    </figure>
</template>
