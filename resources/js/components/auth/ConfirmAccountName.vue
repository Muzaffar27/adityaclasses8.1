<template>
    <section class="confirmation-page" aria-labelledby="name-confirmation-title">
        <div class="confirmation-card">
            <p class="step">Profile update required</p>
            <h1 id="name-confirmation-title">{{ title }}</h1>
            <p class="intro">Save your first name and surname to continue to Aditya Classes.</p>

            <form @submit.prevent="save" :aria-busy="saving">
                <div class="name-field">
                    <label for="confirm-first-name">First name</label>
                    <input id="confirm-first-name" ref="firstName" v-model.trim="form.first_name" autocomplete="given-name"
                        maxlength="127" required :class="{ missing: !form.first_name }" placeholder="Enter your first name"
                        :aria-invalid="errors.first_name ? true : undefined"
                        :aria-describedby="errors.first_name ? 'first-name-error' : undefined" />
                    <p v-if="errors.first_name" id="first-name-error" class="field-error">{{ errors.first_name[0] }}</p>
                </div>
                <div class="name-field">
                    <label for="confirm-last-name">Surname</label>
                    <input id="confirm-last-name" ref="lastName" v-model.trim="form.last_name" autocomplete="family-name"
                        maxlength="127" required :class="{ missing: !form.last_name }" placeholder="Enter your surname"
                        :aria-invalid="errors.last_name ? true : undefined"
                        :aria-describedby="errors.last_name ? 'last-name-error' : undefined" />
                    <p v-if="errors.last_name" id="last-name-error" class="field-error">{{ errors.last_name[0] }}</p>
                </div>

                <p v-if="message" class="field-error" role="alert">{{ message }}</p>
                <button class="button is-primary has-text-white save-button" :disabled="saving || signingOut" type="submit">
                    {{ saving ? 'Saving…' : 'Save name and continue' }}
                </button>
            </form>

            <button class="sign-out" :disabled="saving || signingOut" type="button" @click="signOut">
                {{ signingOut ? 'Signing out…' : 'Sign out' }}
            </button>
        </div>
    </section>
</template>

<script setup>
import { nextTick, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../../stores/auth'
import api from '../../api'

const emit = defineEmits(['confirmed'])
const auth = useAuthStore()
const router = useRouter()
const form = reactive({ first_name: auth.user.first_name || '', last_name: auth.user.last_name || '' })
const title = form.first_name && !form.last_name ? 'Add your surname'
    : form.last_name && !form.first_name ? 'Add your first name'
        : 'Confirm your first name and surname'
const firstName = ref(null)
const lastName = ref(null)
const saving = ref(false)
const signingOut = ref(false)
const errors = ref({})
const message = ref('')

onMounted(() => {
    const missingField = form.first_name ? lastName : firstName
    missingField.value?.focus({ preventScroll: true })
})

async function save() {
    if (saving.value || signingOut.value) return
    errors.value = {}
    message.value = ''
    saving.value = true

    try {
        const { data } = await api.patch('/account/name', form)
        auth.user = data.user
        emit('confirmed')
    } catch (error) {
        errors.value = error.response?.data?.errors || {}
        if (errors.value.first_name || errors.value.last_name) {
            await nextTick()
            const invalidField = errors.value.first_name ? firstName : lastName
            invalidField.value?.focus()
        } else {
            message.value = 'Your name could not be saved. Try again.'
        }
    } finally {
        saving.value = false
    }
}

async function signOut() {
    signingOut.value = true
    await auth.logout()
    await router.replace({ name: 'login' })
}
</script>

<style scoped>
.confirmation-page {
    min-height: 100dvh;
    display: grid;
    place-items: center;
    padding: 1rem;
}

.confirmation-card {
    width: min(100%, 28rem);
    padding: clamp(1.25rem, 5vw, 2rem);
    background: var(--app-panel);
    border: 1px solid var(--app-border);
    border-radius: var(--app-radius);
    box-shadow: var(--app-shadow);
}

.step { color: var(--app-accent); font-size: .875rem; font-weight: 700; }
h1 { font-size: clamp(1.6rem, 5vw, 2rem); font-weight: 750; line-height: 1.2; margin: .4rem 0 .65rem; }
.intro { color: var(--app-muted); margin-bottom: 1.5rem; }
.name-field { display: grid; gap: .35rem; margin-bottom: 1rem; }
.name-field label { font-weight: 650; }
.name-field input {
    width: 100%;
    min-height: 3rem;
    padding: .55rem .75rem;
    border: 1px solid var(--app-border);
    border-radius: .6rem;
    background: var(--app-input);
    color: var(--app-text);
    font: inherit;
    font-size: 1rem;
}
.name-field input.missing { border-color: var(--app-accent); }
.name-field input:focus { outline: 2px solid var(--app-accent); outline-offset: 2px; }
.field-error { color: #fecaca; font-size: .875rem; }
.save-button { width: 100%; min-height: 3rem; height: auto; white-space: normal; margin-top: .5rem; }
.sign-out { display: block; margin: .75rem auto 0; padding: .65rem; border: 0; background: none; color: var(--app-accent); cursor: pointer; }
</style>
