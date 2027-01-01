<template>
    <div class="login-wrapper">
        <div class="login-card">

            <div class="auth-brand">
                <img :src="logoUrl" alt="Aditya Classes">
                <div>
                    <h1 class="login-title">Create Account</h1>
                    <p class="auth-subtitle">{{ storeReturn(route.query.selection) ? 'Create your student account to confirm your course access request.' : 'Start learning with Aditya Classes' }}</p>
                </div>
            </div>

            <form @submit.prevent="submit">

                <div class="field">
                    <label for="register-first-name">First name</label>
                    <input id="register-first-name" v-model.trim="form.first_name" type="text"
                        autocomplete="given-name" maxlength="127" required class="input-field" />
                    <p v-if="errors.first_name" class="error-text">{{ errors.first_name }}</p>
                </div>
                <div class="field">
                    <label for="register-last-name">Surname</label>
                    <input id="register-last-name" v-model.trim="form.last_name" type="text"
                        autocomplete="family-name" maxlength="127" required class="input-field" />
                    <p v-if="errors.last_name" class="error-text">{{ errors.last_name }}</p>
                </div>

                <div class="field">
                    <label for="register-grade">Grade</label>
                    <select id="register-grade" v-model="form.grade_id" required class="input-field">
                        <option value="" disabled>Select your grade</option>
                        <option v-for="grade in grades" :key="grade.id" :value="grade.id">{{ grade.name }}</option>
                    </select>
                    <p v-if="gradeError" class="error-text">Grades unavailable. <button type="button" @click="loadGrades">Try again</button></p>
                    <p v-if="errors.grade_id" class="error-text">{{ errors.grade_id }}</p>
                </div>
                <div class="field">
                    <label>Email</label>
                    <input v-model="form.email" type="email" placeholder="you@email.com" class="input-field" />
                    <p v-if="errors.email" class="error-text">{{ errors.email }}</p>
                </div>

                <div class="field">
                    <label>Password</label>
                    <div class="password-wrapper">
                        <input v-model="form.password" :type="showPassword ? 'text' : 'password'"
                            placeholder="Min 8 characters" class="input-field" />
                        <component :is="showPassword ? EyeSlashIcon : EyeIcon" class="eye-icon mt-1"
                            @click="showPassword = !showPassword" />
                    </div>
                    <p v-if="errors.password" class="error-text">{{ errors.password }}</p>
                </div>

                <div class="field">
                    <label>Confirm Password</label>
                    <div class="password-wrapper">
                        <input v-model="form.passwordConfirmation" :type="showConfirmPassword ? 'text' : 'password'"
                            placeholder="Repeat password" class="input-field" />
                        <component :is="showConfirmPassword ? EyeSlashIcon : EyeIcon" class="eye-icon mt-1"
                            @click="showConfirmPassword = !showConfirmPassword" />
                    </div>
                </div>

                <p v-if="form.passwordConfirmation && !passwordsMatch" class="error-text">
                    Passwords do not match
                </p>
                <p v-if="generalError" class="error-text">{{ generalError }}</p>

                <button type="submit" class="login-btn" :disabled="loading || !passwordsMatch">
                    {{ loading ?
                        'Registering...' : storeReturn(route.query.selection) ? 'Create account and confirm request' : 'Register' }}
                </button>

            </form>

            <p class="register-link">
                Already have an account?
                <router-link :to="{ name: 'login', query: storeReturn(route.query.selection)?.query }">Login</router-link>
            </p>

        </div>
    </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import api from '../../api'
import { useRouter, useRoute } from 'vue-router'
import { storeReturn, completeStoreSignIn } from '@/utils/storeReturn'
import { useAuthStore } from '@/stores/auth'
import { EyeIcon, EyeSlashIcon } from '@heroicons/vue/24/outline'

const router = useRouter()
const route = useRoute()
const auth = useAuthStore()
const logoUrl = '/menu_logo.png';
const grades = ref([])
const gradeError = ref(false)
async function loadGrades() {
    try {
        grades.value = (await api.get('/student-grades')).data
        gradeError.value = !grades.value.length
    } catch { gradeError.value = true }
}
onMounted(loadGrades)

const form = reactive({
    first_name: '',
    last_name: '',
    grade_id: '',
    email: '',
    password: '',
    passwordConfirmation: '',
})

const errors = reactive({})
const generalError = ref('')
const loading = ref(false)
const showPassword = ref(false)
const showConfirmPassword = ref(false)

const passwordsMatch = computed(() =>
    form.password && form.password === form.passwordConfirmation
);

async function submit() {
    Object.keys(errors).forEach(k => delete errors[k])
    generalError.value = ''
    loading.value = true

    try {
        await auth.register({
            first_name: form.first_name,
            last_name: form.last_name,
            grade_id: form.grade_id,
            email: form.email,
            password: form.password,
            password_confirmation: form.passwordConfirmation,
        })
        router.replace(completeStoreSignIn(route.query.selection) || { name: 'home' })
    } catch (err) {
        if (err.response?.data?.errors) {
            for (const [field, messages] of Object.entries(err.response.data.errors)) {
                errors[field] = messages[0]
            }
        } else {
            generalError.value = err.response?.data?.message || 'Something went wrong. Please try again.'
        }
    } finally {
        loading.value = false
    }
}
</script>

<style scoped src="./auth.css"></style>

<style scoped>
.login-card {
    max-width: 460px;
}

.auth-brand {
    margin-bottom: 20px;
}
</style>
