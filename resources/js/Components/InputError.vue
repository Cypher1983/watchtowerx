<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';

const props = defineProps({
    message: {
        type: String,
    },
});

// Link this error to the field it belongs to, so screen readers announce the
// field as invalid and read the message with it (aria-invalid +
// aria-describedby). The field is the nearest preceding sibling that is, or
// contains, a form control, which is how every form places its errors, so the
// pages don't need to pass ids around.
const root = ref(null);
const errorId = `${useId()}-error`;
const CONTROL = 'input:not([type="hidden"]), select, textarea';

const findControl = () => {
    for (let el = root.value?.previousElementSibling; el; el = el.previousElementSibling) {
        if (el.matches(CONTROL)) return el;
        const inner = el.querySelector(CONTROL);
        if (inner) return inner;
    }
    return null;
};

const setDescribedBy = (control, add) => {
    const ids = new Set((control.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
    add ? ids.add(errorId) : ids.delete(errorId);
    ids.size ? control.setAttribute('aria-describedby', [...ids].join(' ')) : control.removeAttribute('aria-describedby');
};

let linked = null;

const link = () => {
    const control = findControl();
    if (linked && linked !== control) unlink();
    if (!control) return;

    linked = control;
    setDescribedBy(control, Boolean(props.message));
    props.message ? control.setAttribute('aria-invalid', 'true') : control.removeAttribute('aria-invalid');
};

const unlink = () => {
    if (!linked) return;
    setDescribedBy(linked, false);
    linked.removeAttribute('aria-invalid');
    linked = null;
};

onMounted(link);
watch(() => props.message, () => nextTick(link));
onBeforeUnmount(unlink);
</script>

<template>
    <div ref="root" v-show="message">
        <p :id="errorId" class="text-sm text-(--status-error)">
            {{ message }}
        </p>
    </div>
</template>
