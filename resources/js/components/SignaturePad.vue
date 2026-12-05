<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const props = withDefaults(
    defineProps<{
        processing?: boolean;
    }>(),
    {
        processing: false,
    },
);

const emit = defineEmits<{
    save: [file: File];
    cancel: [];
}>();

const canvas = ref<HTMLCanvasElement | null>(null);
const hasInk = ref(false);
const drawing = ref(false);

let context: CanvasRenderingContext2D | null = null;
let lastPoint: { x: number; y: number } | null = null;
let inkBounds: { minX: number; minY: number; maxX: number; maxY: number } | null = null;

function extendBounds(point: { x: number; y: number }): void {
    if (!inkBounds) {
        inkBounds = { minX: point.x, minY: point.y, maxX: point.x, maxY: point.y };

        return;
    }

    inkBounds.minX = Math.min(inkBounds.minX, point.x);
    inkBounds.minY = Math.min(inkBounds.minY, point.y);
    inkBounds.maxX = Math.max(inkBounds.maxX, point.x);
    inkBounds.maxY = Math.max(inkBounds.maxY, point.y);
}

function configureCanvas(): void {
    const element = canvas.value;

    if (!element) {
        return;
    }

    const rect = element.getBoundingClientRect();

    if (rect.width === 0 || rect.height === 0) {
        return;
    }

    const ratio = window.devicePixelRatio || 1;
    element.width = Math.round(rect.width * ratio);
    element.height = Math.round(rect.height * ratio);

    context = element.getContext('2d');

    if (!context) {
        return;
    }

    context.scale(ratio, ratio);
    context.lineWidth = 2.4;
    context.lineCap = 'round';
    context.lineJoin = 'round';
    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, rect.width, rect.height);
    context.strokeStyle = '#0f172a';
    context.fillStyle = '#0f172a';

    hasInk.value = false;
    drawing.value = false;
    lastPoint = null;
    inkBounds = null;
}

function point(event: PointerEvent): { x: number; y: number } {
    const rect = canvas.value!.getBoundingClientRect();

    return {
        x: event.clientX - rect.left,
        y: event.clientY - rect.top,
    };
}

function start(event: PointerEvent): void {
    const element = canvas.value;

    if (!element || !context) {
        return;
    }

    event.preventDefault();

    try {
        element.setPointerCapture(event.pointerId);
    } catch {
        // Pointer capture is best-effort; drawing still works without it.
    }

    drawing.value = true;
    lastPoint = point(event);
    extendBounds(lastPoint);

    context.beginPath();
    context.arc(lastPoint.x, lastPoint.y, 1.2, 0, Math.PI * 2);
    context.fill();
    hasInk.value = true;
}

function move(event: PointerEvent): void {
    if (!drawing.value || !context || !lastPoint) {
        return;
    }

    event.preventDefault();

    const next = point(event);

    context.beginPath();
    context.moveTo(lastPoint.x, lastPoint.y);
    context.lineTo(next.x, next.y);
    context.stroke();

    extendBounds(next);
    lastPoint = next;
    hasInk.value = true;
}

function end(event: PointerEvent): void {
    drawing.value = false;
    lastPoint = null;

    try {
        canvas.value?.releasePointerCapture(event.pointerId);
    } catch {
        // Ignore pointers that were never captured.
    }
}

function clear(): void {
    const element = canvas.value;

    if (!element || !context) {
        return;
    }

    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, element.clientWidth, element.clientHeight);
    context.fillStyle = '#0f172a';
    hasInk.value = false;
    lastPoint = null;
    inkBounds = null;
}

function save(): void {
    const element = canvas.value;

    if (!element || !hasInk.value || !inkBounds || props.processing) {
        return;
    }

    const rect = element.getBoundingClientRect();
    const ratio = rect.width > 0 ? element.width / rect.width : 1;
    const padding = 16;

    const left = Math.max(0, inkBounds.minX - padding);
    const top = Math.max(0, inkBounds.minY - padding);
    const right = Math.min(rect.width, inkBounds.maxX + padding);
    const bottom = Math.min(rect.height, inkBounds.maxY + padding);
    const width = Math.max(1, right - left);
    const height = Math.max(1, bottom - top);

    const output = document.createElement('canvas');
    output.width = Math.max(1, Math.round(width * ratio));
    output.height = Math.max(1, Math.round(height * ratio));

    const outputContext = output.getContext('2d');

    if (!outputContext) {
        return;
    }

    outputContext.fillStyle = '#ffffff';
    outputContext.fillRect(0, 0, output.width, output.height);
    outputContext.drawImage(element, left * ratio, top * ratio, width * ratio, height * ratio, 0, 0, output.width, output.height);

    output.toBlob((blob) => {
        if (!blob) {
            return;
        }

        emit('save', new File([blob], `tanda-tangan-${Date.now()}.png`, { type: 'image/png' }));
    }, 'image/png');
}

onMounted(() => {
    nextTick(configureCanvas);
    window.addEventListener('resize', configureCanvas);
});

onBeforeUnmount(() => {
    window.removeEventListener('resize', configureCanvas);
});
</script>

<template>
    <div class="space-y-2">
        <div class="relative overflow-hidden rounded-md border border-dashed border-border bg-white">
            <canvas
                ref="canvas"
                class="block h-40 w-full cursor-crosshair touch-none"
                :aria-label="t('signatures.drawAria')"
                @pointerdown="start"
                @pointermove="move"
                @pointerup="end"
                @pointercancel="end"
            />
            <span
                v-if="!hasInk"
                class="pointer-events-none absolute inset-0 flex items-center justify-center px-4 text-center text-xs text-muted-foreground"
            >
                {{ t('signatures.drawHere') }}
            </span>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <Button type="button" size="sm" :disabled="!hasInk || props.processing" @click="save">{{ t('signatures.saveDrawing') }}</Button>
            <Button type="button" size="sm" variant="outline" :disabled="props.processing" @click="clear">{{ t('signatures.clear') }}</Button>
            <Button type="button" size="sm" variant="ghost" :disabled="props.processing" @click="emit('cancel')">{{ t('signatures.cancel') }}</Button>
        </div>

        <p v-if="props.processing" class="text-[11px] font-medium text-muted-foreground">{{ t('signatures.uploading') }}</p>
        <p v-else class="text-[11px] leading-4 text-muted-foreground">{{ t('signatures.drawHint') }}</p>
    </div>
</template>
