<template>
    <transition name="fade">
        <div v-if="modelValue" ref="modalRoot" class="modal-overlay" :class="{ 'is-priority': priority }"
            role="dialog" aria-modal="true" :aria-label="title" @click.self="handleOverlay" @keydown.esc.stop="handleOverlay">

            <div class="glass-modal glass-card" :class="{ 'is-wide': size === 'wide' }">

                <!-- HEADER -->
                <div v-if="title" class="modal-header">
                    {{ title }}
                </div>

                <div v-else-if="$slots.header" class="modal-header">
                    <slot name="header" />
                </div>

                <!-- BODY -->
                <div class="modal-body">
                    <slot />

                    <!-- optional message prop -->
                    <p v-if="message">{{ message }}</p>
                </div>

                <!-- FOOTER -->
                <div class="modal-footer">

                    <!-- DEFAULT ACTIONS (confirm mode) -->
                    <template v-if="type === 'confirm'">

                        <button class="button is-primary has-text-white is-small" @click="onConfirmClick"
                            :disabled="loading">
                            {{ confirmText }}
                        </button>

                        <button class="button is-light is-small" @click="close" :disabled="loading">
                            {{ cancelText }}
                        </button>

                    </template>

                    <!-- CUSTOM FOOTER SLOT -->
                    <slot v-else name="footer" />

                </div>

            </div>

        </div>
    </transition>
</template>

<script setup>
import { nextTick, watch } from 'vue';
import { useModal } from '../../composables/modal';

const props = defineProps({
    modelValue: Boolean,
    priority: Boolean,

    // 🔥 reusable props
    title: String,
    message: String,

    // alert | confirm
    type: {
        type: String,
        default: "alert"
    },

    confirmText: {
        type: String,
        default: "Confirm"
    },

    cancelText: {
        type: String,
        default: "Cancel"
    },

    closeOnOverlay: {
        type: Boolean,
        default: true
    },

    loading: {
        type: Boolean,
        default: false
    },

    size: {
        type: String,
        default: "default"
    }
});

const emit = defineEmits([
    "update:modelValue",
    "confirm",
    "cancel"
]);

const { modalRoot, close, handleOverlay } = useModal(props, emit, { emitCancel: true });
let previousFocus;
watch(() => props.modelValue, async (visible) => {
    if (!props.priority) return;
    if (visible) {
        previousFocus = document.activeElement;
        await nextTick();
        modalRoot.value?.querySelector('button')?.focus();
    } else if (previousFocus?.isConnected) {
        previousFocus.focus();
    }
});

const onConfirmClick = () => {
    emit("confirm");
};

</script>

<style scoped>
.modal-overlay {
    position: fixed;
    inset: 0;
    background: var(--app-overlay);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 999;
    opacity: 1;
    will-change: opacity;
}

.modal-overlay.is-priority {
    z-index: 11000;
}

.glass-modal {
    width: 300px;
    max-width: 90%;
    height: auto;

    display: flex;
    flex-direction: column;
    gap: 10px;
    text-align: center;

    padding: 14px;
    border-radius: 14px;

    background: var(--app-modal);
    border: 1px solid rgba(255, 255, 255, 0.12);

    box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);

    transform: translateZ(0);
    will-change: transform, opacity;

    animation: pop 0.16s ease-out forwards;
}

.glass-modal:hover {
    transform: scale(1);
    background: var(--app-modal);
    border-color: rgba(255, 255, 255, 0.12);
    box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
}

.glass-modal.is-wide {
    max-height: min(90vh, 760px);
    width: min(680px, calc(100% - 28px));
}

.glass-modal.is-wide .modal-body {
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: 2px;
    text-align: left;
}

@keyframes pop {
    from {
        transform: scale(0.96) translateY(6px);
        opacity: 0;
    }

    to {
        transform: scale(1) translateY(0);
        opacity: 1;
    }
}

.modal-header {
    font-weight: 600;
    font-size: 14px;
}

.modal-footer {
    display: flex;
    justify-content: center;
    gap: 8px;
}
</style>
