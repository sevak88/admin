<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { isPhoneLayout } from '@/lib/viewport';

/**
 * Where a dropdown's panel opens. From `sm` up the panel keeps its own anchored position: rendered in place,
 * or teleported to the body with `teleport="always"` for fixed panels that a scrolling box would clip.
 * Below `sm` it is teleported to a fixed frame that drops from its control, or rises when there is more room
 * above. The frame is as wide as its content, at least the control's width, and lines up with the control,
 * moving left only as far as needed to stay on the screen.
 *
 * Inside a modal `<dialog>` it teleports into that dialog, because the body sits below the top layer.
 * The default slot gets `floating`, so the panel can drop its anchored position classes.
 */
const props = withDefaults(
    defineProps<{
        open: boolean;
        /** `menu` for menus and panels, `control` for selects and date pickers, which open above a menu holding them. */
        level?: 'menu' | 'control';
        teleport?: 'phone' | 'always';
        /** The control the panel drops from below `sm`. Defaults to the element holding the layer. */
        anchor?: HTMLElement | null;
    }>(),
    { level: 'control', teleport: 'phone', anchor: null },
);

/** The space kept between the panel and the control, and between the panel and the screen's edge. */
const OFFSET = 4;
const EDGE = 8;
/** The least space kept between the panel and the screen's left and right edges. */
const GUTTER = 16;

const marker = ref<HTMLElement>();
const frame = ref<HTMLElement>();
const target = ref<string | HTMLElement>('body');
const position = ref<Record<string, string>>({});
const floating = computed(() => isPhoneLayout.value);

/**
 * Below the control when the panel fits there or there is more room below, otherwise above it.
 * The frame's height is capped to the room it gets, and scrolls inside itself beyond that.
 * Its width is measured first, so the left edge can be kept on the screen.
 */
function place(): void {
    const bounds = (props.anchor ?? marker.value?.parentElement)?.getBoundingClientRect();

    if (!bounds || !frame.value) {
        return;
    }

    const maxWidth = window.innerWidth - GUTTER * 2;
    const minWidth = Math.min(bounds.width, maxWidth);

    frame.value.style.minWidth = `${minWidth}px`;
    frame.value.style.maxWidth = `${maxWidth}px`;

    const width = frame.value.offsetWidth;
    const left = Math.min(Math.max(GUTTER, bounds.left), window.innerWidth - width - GUTTER);
    const roomBelow = window.innerHeight - bounds.bottom - OFFSET - EDGE;
    const roomAbove = bounds.top - OFFSET - EDGE;
    const opensUpward = frame.value.scrollHeight > roomBelow && roomAbove > roomBelow;

    const sizes = { left: `${left}px`, minWidth: `${minWidth}px`, maxWidth: `${maxWidth}px` };

    position.value = opensUpward
        ? { ...sizes, bottom: `${window.innerHeight - bounds.top + OFFSET}px`, maxHeight: `${roomAbove}px` }
        : { ...sizes, top: `${bounds.bottom + OFFSET}px`, maxHeight: `${roomBelow}px` };
}

function follow(isFollowing: boolean): void {
    const method = isFollowing ? 'addEventListener' : 'removeEventListener';

    window[method]('scroll', place, { capture: true, passive: true });
    window[method]('resize', place);
}

watch(
    () => props.open && floating.value,
    async (isPlaced) => {
        follow(isPlaced);

        if (isPlaced) {
            await nextTick();
            place();
        }
    },
);

onMounted(() => {
    target.value = marker.value?.closest('dialog') ?? 'body';
});

onBeforeUnmount(() => follow(false));
</script>

<template>
    <span ref="marker" hidden />
    <Teleport :to="target" :disabled="!floating && props.teleport === 'phone'">
        <!--
            Pointer presses inside stop here, so the outside-press checks of a popover holding this dropdown,
            such as the inline editor, never see presses in the teleported panel.
        -->
        <div
            v-if="floating"
            v-show="open"
            ref="frame"
            class="fixed flex w-max flex-col overflow-y-auto"
            :class="level === 'control' ? 'z-[60]' : 'z-50'"
            :style="position"
            data-popover-frame
            @pointerdown.stop
        >
            <slot :floating="true" />
        </div>
        <slot v-else :floating="false" />
    </Teleport>
</template>
