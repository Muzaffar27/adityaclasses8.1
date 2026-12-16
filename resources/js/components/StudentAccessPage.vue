<template>
    <Layout title="Student Access" :show-back="false">
        <div class="store-page classroom-page">
            <div v-if="loading" class="store-state" role="status"><Loader /><p>Loading subjects…</p></div>
            <div v-else-if="catalogError" class="store-state" role="alert">
                <h2>Subjects could not be loaded</h2>
                <button type="button" class="button is-primary" @click="loadCatalog">Try again</button>
            </div>
            <p v-else-if="!options.length" class="store-state">No subjects are available yet.</p>

            <form v-else class="classroom-grid" @submit.prevent="submit">
              <div class="store-card classroom-form">
                <h2 class="classroom-form-heading">Request subject access</h2>

                <div class="classroom-fields">
                    <div class="classroom-field">
                        <label for="classroom-grade">Grade</label>
                        <select id="classroom-grade" v-model="gradeFilter" :disabled="sending" @change="packageFilter = ''">
                            <option value="">All grades</option>
                            <option v-for="group in gradeGroups" :key="group.id" :value="group.id">{{ group.name }}</option>
                        </select>
                    </div>
                    <div class="classroom-field">
                        <label for="classroom-package">Package</label>
                        <select id="classroom-package" v-model="packageFilter" :disabled="sending">
                            <option value="">All packages</option>
                            <option v-for="pkg in availablePackages" :key="pkg.id" :value="pkg.id">
                                {{ pkg.name }}{{ gradeFilter ? '' : ` · ${pkg.grade_name}` }}
                            </option>
                        </select>
                    </div>

                    <div class="classroom-field" @keydown.esc.prevent="closePicker">
                        <label id="classroom-subject-label" for="classroom-subject">Subjects</label>
                        <button id="classroom-subject" ref="subjectTrigger" class="subject-trigger" type="button"
                            aria-labelledby="classroom-subject-label classroom-subject-value" :aria-expanded="pickerOpen"
                            :aria-controls="pickerOpen ? 'classroom-subject-options' : undefined" :disabled="sending"
                            @click="pickerOpen = !pickerOpen">
                            <span id="classroom-subject-value">{{ selections.length ? `${selections.length} selected` : 'Choose subjects' }}</span>
                            <ChevronDownIcon aria-hidden="true" />
                        </button>

                        <div v-if="pickerOpen" id="classroom-subject-options" class="subject-panel">
                            <div v-if="availableGroups.length" class="subject-options">
                                <fieldset v-for="group in availableGroups" :key="group.id" class="subject-group">
                                    <legend>{{ group.name }}</legend>
                                    <label v-for="option in group.options" :key="option.key" class="subject-toggle">
                                        <input type="checkbox" :checked="selectedKeys.has(option.key)" :disabled="sending" @change="toggleOption(option)" />
                                        <span class="option-copy">
                                            <strong>{{ option.name }}</strong>
                                            <small v-if="option.packageSubjects">{{ option.packageSubjects }}</small>
                                        </span>
                                    </label>
                                </fieldset>
                            </div>
                            <p v-else class="selection-hint">No subjects for this selection.</p>
                        </div>
                    </div>
                </div>
              </div>

              <aside class="store-card classroom-selection" aria-labelledby="classroom-selection-heading">
                    <h2 id="classroom-selection-heading">Your request</h2>
                    <p v-if="!selections.length && !message" class="selection-hint classroom-empty">No subjects selected.</p>
                    <div v-for="option in selections" :key="option.key" class="selection-row">
                        <div class="option-copy selection-title">
                            <strong>{{ option.name }}</strong>
                            <small>{{ option.gradeName }}<template v-if="option.packageSubjects"> · {{ option.packageSubjects }}</template></small>
                        </div>
                        <div class="classroom-field selection-term">
                            <label :for="`access-term-${option.key}`">Access length<span class="is-sr-only"> for {{ option.name }}, {{ option.gradeName }}</span></label>
                            <select :id="`access-term-${option.key}`" v-model="option.duration" :disabled="sending" @change="clearFeedback">
                                <option v-for="term in packageTerms" :key="term.months" :value="term.months">{{ term.months }} months</option>
                            </select>
                        </div>
                        <button type="button" class="selection-remove" :disabled="sending"
                            :aria-label="`Remove ${option.name}, ${option.gradeName}`" @click="removeOption(option.key)">
                            <XMarkIcon aria-hidden="true" />
                        </button>
                    </div>
                <div v-if="selections.length" class="classroom-actions">
                    <button class="button is-primary request-button" type="submit" :disabled="sending" :class="{ 'is-loading': sending }">Request access</button>
                </div>
                <p v-if="submitError" class="request-feedback has-text-danger-light" role="alert">{{ submitError }}</p>
                <p v-if="message" class="request-feedback has-text-success-light" role="status">{{ message }}</p>
              </aside>
            </form>
        </div>
    </Layout>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { ChevronDownIcon, XMarkIcon } from '@heroicons/vue/24/outline'
import api from '../api'
import { packageTerms } from '../utils/packagePricing.mjs'
import Layout from './common/Layout.vue'
import Loader from './common/Loader.vue'

const packages = ref([])
const gradeFilter = ref('')
const packageFilter = ref('')
const pickerOpen = ref(false)
const subjectTrigger = ref(null)
const selections = ref([])
const loading = ref(true)
const catalogError = ref(false)
const sending = ref(false)
const submitError = ref('')
const message = ref('')
const order = new Intl.Collator(undefined, { numeric: true })

function catalogOptions(catalog) {
    const entries = new Map()
    for (const pkg of catalog) {
        if (pkg.whole_package) {
            const key = `package-${pkg.id}`
            entries.set(key, { key, packageId: pkg.id, name: pkg.name, gradeId: pkg.grade_id, gradeName: pkg.grade_name,
                packageSubjects: pkg.items.map(item => item.subject).join(', ') })
            continue
        }
        for (const item of pkg.items) {
            const key = `subject-${item.grade_id}-${item.subject_id}`
            if (!entries.has(key)) {
                entries.set(key, { key, packageId: pkg.id, itemId: item.id, name: item.subject, gradeId: item.grade_id, gradeName: item.grade_name })
            }
        }
    }
    return [...entries.values()].sort((first, second) => order.compare(first.gradeName, second.gradeName)
        || order.compare(first.name, second.name))
}

function groupByGrade(options) {
    const groups = new Map()
    for (const option of options) {
        if (!groups.has(option.gradeId)) groups.set(option.gradeId, { id: option.gradeId, name: option.gradeName, options: [] })
        groups.get(option.gradeId).options.push(option)
    }
    return [...groups.values()]
}

const options = computed(() => catalogOptions(packages.value))
const gradeGroups = computed(() => groupByGrade(options.value))
const availablePackages = computed(() => packages.value.filter(pkg => !gradeFilter.value || pkg.grade_id === gradeFilter.value
    || (!pkg.whole_package && pkg.items.some(item => item.grade_id === gradeFilter.value))))
const availableGroups = computed(() => groupByGrade(catalogOptions(availablePackages.value
    .filter(pkg => !packageFilter.value || pkg.id === packageFilter.value)))
    .filter(group => !gradeFilter.value || group.id === gradeFilter.value))
const selectedKeys = computed(() => new Set(selections.value.map(option => option.key)))

onMounted(loadCatalog)

async function loadCatalog() {
    loading.value = true
    catalogError.value = false
    try {
        packages.value = (await api.get('/classroom-access/catalog')).data
    } catch {
        catalogError.value = true
    } finally {
        loading.value = false
    }
}

function closePicker() {
    if (!pickerOpen.value) return
    pickerOpen.value = false
    subjectTrigger.value?.focus()
}

function toggleOption(option) {
    if (selectedKeys.value.has(option.key)) {
        removeOption(option.key)
        return
    }
    selections.value.push({ ...option, duration: packageTerms[0].months })
    clearFeedback()
}

function removeOption(key) {
    selections.value = selections.value.filter(option => option.key !== key)
    clearFeedback()
}

function clearFeedback() {
    message.value = ''
    submitError.value = ''
}

async function submit() {
    if (!selections.value.length || sending.value) return
    pickerOpen.value = false
    sending.value = true
    clearFeedback()
    try {
        const grouped = new Map()
        for (const option of selections.value) {
            const key = `${option.packageId}:${option.duration}`
            if (!grouped.has(key)) grouped.set(key, { package_id: option.packageId, duration_months: option.duration })
            if (option.itemId) {
                const request = grouped.get(key)
                request.item_ids ??= []
                request.item_ids.push(option.itemId)
            }
        }
        const { data } = await api.post('/classroom-access/request', { selections: [...grouped.values()] })
        selections.value = []
        message.value = data.message
    } catch (error) {
        submitError.value = error.response?.data?.message || 'Request could not be sent. Try again.'
    } finally {
        sending.value = false
    }
}
</script>

<style scoped src="./common/store.css"></style>

<style scoped>
.classroom-page { max-width: 1040px; }
.classroom-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: 14px; align-items: start; }
.classroom-form { padding: clamp(14px, 3vw, 24px); }
.classroom-form-heading, .classroom-selection h2 { color: #f1f5f9; font-size: .95rem; font-weight: 700; }
.classroom-form-heading { margin-bottom: 14px; }
.classroom-fields { display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; }
.classroom-field { display: grid; gap: 5px; min-width: 0; }
.classroom-field label { color: #e2e8f0; font-size: .82rem; font-weight: 600; }
.classroom-field select, .subject-trigger {
    width: 100%;
    min-width: 0;
    min-height: 44px;
    padding: 0 32px 0 10px;
    border: 1px solid #414963;
    border-radius: 9px;
    background-color: #141827;
    color: #f1f5f9;
    font: inherit;
    font-size: .9rem;
}
.classroom-field select:focus-visible { outline: 2px solid #a5b4fc; outline-offset: 2px; }
.subject-trigger { display: flex; align-items: center; justify-content: space-between; padding-right: 12px; cursor: pointer; }
.subject-trigger svg { width: 16px; height: 16px; color: #a5b4fc; }
.subject-trigger[aria-expanded="true"] svg { transform: rotate(180deg); }
.subject-panel { border: 1px solid #414963; border-radius: 9px; padding: 8px 10px; background: #202638; }
.subject-options { max-height: 240px; overflow: auto; }
.subject-group { min-width: 0; }
.subject-group + .subject-group { margin-top: 8px; padding-top: 6px; border-top: 1px solid #343c57; }
.subject-group legend { padding: 4px 2px; color: #a5b4fc; font-size: .8rem; font-weight: 600; }
.subject-group label { padding: 0 4px; }
.classroom-selection { display: grid; gap: 8px; padding: clamp(14px, 3vw, 24px); }
.classroom-empty { margin: 0; }
.selection-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(130px, .56fr) auto;
    align-items: center;
    gap: 10px;
    padding: 9px 10px;
    border: 1px solid #343c57;
    border-radius: 9px;
    background: #202638;
}
.selection-title strong { color: #f1f5f9; }
.selection-remove {
    display: grid;
    place-items: center;
    width: 44px;
    height: 44px;
    border: 0;
    border-radius: 8px;
    background: none;
    color: #c7d2fe;
    cursor: pointer;
}
.selection-remove:hover:not(:disabled) { background: #2c3357; }
.selection-remove svg { width: 18px; }
.classroom-actions { display: flex; justify-content: flex-end; margin-top: 14px; }
.request-feedback { margin-top: 12px; font-size: .88rem; }

@media (max-width: 440px) {
    .selection-row { grid-template-columns: minmax(0, 1fr) auto; gap: 6px 10px; }
    .selection-term { grid-column: 1 / -1; grid-row: 2; }
    .selection-remove { grid-column: 2; grid-row: 1; }
}

@media (min-width: 820px) {
    .classroom-grid { grid-template-columns: minmax(0, .86fr) minmax(0, 1fr); }
}
</style>
