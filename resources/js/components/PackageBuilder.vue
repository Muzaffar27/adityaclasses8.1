<template>
    <div class="package-container p-3">

        <!-- HEADER -->
        <div class="is-flex is-justify-content-space-between is-align-items-center mb-3">

            <div>
                <h1 class="title is-5 has-text-white mb-1">
                    {{ isEdit ? "Edit Package" : "Create Package" }}
                </h1>
                <p class="has-text-grey is-size-7">
                    Bundle subjects into structured packages
                </p>
            </div>

            <div v-if="!isEdit" class="package-actions">
                <button class="package-action-btn is-primary-action" @click="submit" :disabled="loading">
                    <span v-if="!loading">
                        {{ isEdit ? "Update" : "Create" }}
                    </span>
                    <span v-else>
                        Loading..
                    </span>
                </button>
            </div>


        </div>

        <!-- CARD -->
        <div class="glass-card compact-card p-4">

            <!-- =========================
                 MAIN PACKAGE INFO (KEEP ALL)
                 ========================= -->
            <div class="section-title package-title">
                📦 Package Details
            </div>

            <div class="columns is-mobile is-variable is-2 mb-2">

                <!-- NAME -->
                <div class="column is-6">
                    <label class="custom-label">Package Name</label>
                    <input class="input custom-input" v-model="form.name" />
                </div>

                <!-- MAIN GRADE (✔ RESTORED) -->
                <div class="column is-3">
                    <label class="custom-label">Package Grade</label>
                    <select v-model="form.grade_id" class="input custom-input">
                        <option :value="null">Select Grade</option>
                        <option v-for="g in grades" :key="g.id" :value="g.id">
                            {{ g.name }}
                        </option>
                    </select>
                </div>

                <!-- MAIN SUBJECT (✔ RESTORED) -->
                <div class="column is-3">
                    <label class="custom-label" for="package-subject">Package Subject (optional)</label>
                    <select id="package-subject" v-model="form.subject_id" class="input custom-input">
                        <option :value="null">No main subject</option>
                        <option v-for="s in subjects" :key="s.id" :value="s.id">
                            {{ s.name }}
                        </option>
                    </select>
                </div>

                <!-- BASE PRICE -->
                <!-- <div class="column is-3">
                    <label class="custom-label">Base Price (Rs)</label>
                    <input class="input custom-input" type="number" v-model="form.base_price" />
                </div> -->

            </div>

            <div v-if="form.subject_id == null" class="package-settings">
                <fieldset class="course-config">
                    <legend>Pricing</legend>
                    <label class="radio">
                        <input type="radio" :name="'package-pricing-' + (editPackage?.id ?? 'new')"
                            :checked="form.whole_package" @change="setWholePackage(true)" />
                        <span><strong>Price subjects as one package</strong><small>One total per term. Students request all subjects together.</small></span>
                    </label>
                    <label class="radio">
                        <input type="radio" :name="'package-pricing-' + (editPackage?.id ?? 'new')"
                            :checked="!form.whole_package" @change="setWholePackage(false)" />
                        <span><strong>Price each subject separately</strong><small>Students pick their subjects and a term for each.</small></span>
                    </label>
                </fieldset>

                <fieldset v-if="wholePackage" class="course-config">
                    <legend>My Courses display</legend>
                    <label class="radio">
                        <input type="radio" :name="'my-courses-display-' + (editPackage?.id ?? 'new')"
                            v-model="form.group_in_my_courses" :value="true" />
                        <span><strong>Show one package first</strong><small>Students open the package, then pick a subject.</small></span>
                    </label>
                    <label class="radio">
                        <input type="radio" :name="'my-courses-display-' + (editPackage?.id ?? 'new')"
                            v-model="form.group_in_my_courses" :value="false" />
                        <span><strong>Show each subject separately</strong><small>Students open each subject directly.</small></span>
                    </label>
                    <label v-if="form.group_in_my_courses" class="group-name-field">
                        <span>
                            <span class="custom-label">Name students will see</span>
                        </span>
                        <input v-model.trim="form.my_courses_group_name" class="input custom-input" maxlength="100"
                            :placeholder="form.name || 'Optional'" />
                    </label>
                </fieldset>
            </div>

            <div class="section-title subject-title">
                📚 Subject Details
            </div>

            <!-- =========================
                 ITEM CREATOR
                 ========================= -->

            <label class="custom-label">Subject</label>

            <div class="subjects-row">
                <label v-for="s in subjects" :key="s.id" class="subject-pill-glass"
                    :class="{ 'is-active': newItem.subjects.includes(s.id) }">
                    <input type="radio" name="single-subject" :value="s.id" v-model="singleSubject"
                        @change="selectSubject(s.id)" />
                    <span>{{ s.name }}</span>
                </label>
            </div>

            <div class="is-flex is-gap-2 is-align-items-end mt-2">

                <div style="flex:2;">
                    <label class="custom-label">Grade</label>
                    <select v-model="newItem.grade_id" class="input custom-input">
                        <option :value="null">Default</option>
                        <option v-for="g in grades" :key="g.id" :value="g.id">
                            {{ g.name }}
                        </option>
                    </select>
                </div>

                <button class="button is-primary is-small has-text-white" style="height:34px;"
                    :disabled="!newItem.subjects.length" @click="handleItemSave">
                    {{ editingIndex === null ? "Add" : "Update" }}
                </button>

            </div>

            <!-- SUBJECTS -->


            <div class="section-title list-title">
                📋 Package Contents
            </div>

            <p v-if="!wholePackage" class="pricing-help">Click a subject to edit its term prices and discounts.</p>
            <!-- =========================
                 ITEMS LIST
                 ========================= -->
            <div class="items-mini is-clickable">

                <div v-for="(item, index) in form.items" :key="index" class="item-mini"
                    :class="{ editing: pricingIndex === index }" @click="loadItem(index)"
                    role="button" tabindex="0" :aria-pressed="pricingIndex === index"
                    @keydown.enter.self.prevent="loadItem(index)" @keydown.space.self.prevent="loadItem(index)">

                    <!-- GRADE -->
                    <div class="is-flex is-flex-direction-column">
                        <span v-if="item.grade_id" class="has-text-grey is-size-7" style="font-size:0.6rem;">
                            {{ getGradeName(item.grade_id) }}
                        </span>
                    </div>

                    <!-- SUBJECTS -->
                    <div class="subjects">
                        <span v-for="s in item.subjects" :key="s" class="tag is-dark-accent">
                            {{ getSubjectName(s) }}
                        </span>
                    </div>

                    <!-- DELETE -->
                    <button class="delete-btn" @click.stop="removeItem(index)">
                        ✕
                    </button>

                </div>

            </div>

            <div class="section-title price-title">
                {{ wholePackage ? 'Package prices' : 'Price Details' }}<span v-if="!wholePackage && pricingItem"> - {{ pricingSubjectName }}</span>
            </div>
            <div v-if="wholePackage" class="duration-price-fields mt-2">
                <div v-for="term in packageTerms" :key="term.months" class="term-price-card">
                    <label class="custom-label" :for="term.key + '-package-price'">{{ term.label }} total (Rs)</label>
                    <input :id="term.key + '-package-price'" v-model.number="wholeTermPrices[term.key]"
                        class="input custom-input" type="number" min="0" step="0.01" />
                </div>
            </div>

            <p v-if="!wholePackage && pricingItem" class="pricing-help">Prices and discounts below apply only to {{ pricingSubjectName }}. Select another subject above to edit its prices.</p>
            <p v-else-if="!wholePackage" class="pricing-help">Add a subject to Package Contents to set its prices and discounts.</p>
            <!-- TERM PRICES -->
            <div v-if="!wholePackage && pricingItem" class="total-bar mt-2">
                <div class="duration-price-fields">
                    <div v-for="term in packageTerms" :key="term.months" class="term-price-card">
                        <label class="custom-label" :for="term.key + '-price'">{{ term.label }} - price (Rs)</label>
                        <input :id="term.key + '-price'" class="input custom-input" type="number" min="0" step="0.01"
                            :value="selectedTermPrice(term).original" @input="updateSubjectPricing(term, '_price', $event.target.value)" />
                        <label class="custom-label mt-2" :for="term.key + '-discount'">Discount (%)</label>
                        <input :id="term.key + '-discount'" class="input custom-input" type="number" min="0" max="100" step="0.01"
                            :value="selectedTermPrice(term).discount" @input="updateSubjectPricing(term, '_discount_percent', $event.target.value)" />
                        <p class="term-final mt-2">Final price: <strong>Rs {{ selectedTermPrice(term).final.toFixed(2) }}</strong></p>
                    </div>
                </div>
            </div>

            <div v-if="isEdit" class="package-actions package-actions-footer">
                <button class="package-action-btn is-secondary" @click="$emit('cancel')" :disabled="loading">
                    Cancel
                </button>
                <button class="package-action-btn is-primary-action" @click="submit" :disabled="loading">
                    {{ loading ? 'Loading..' : 'Update' }}
                </button>
            </div>

        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted } from "vue";
import api from "../api";
import { packageTerms, subjectTermPrice, termPrice } from "../utils/packagePricing.mjs";
import { useCacheStore } from "../stores/cache";
import { storeToRefs } from "pinia";
import { showAlert } from "../composables/dialog";

const cacheStore = useCacheStore();
const { subjects, grades } = storeToRefs(cacheStore);

const props = defineProps({
    editPackage: Object
});

const emit = defineEmits(["saved", "cancel"]);

const isEdit = computed(() => !!props.editPackage);
const editingIndex = ref(null);
const pricingIndex = ref(null);
const pricingItem = computed(() => form.value.items[pricingIndex.value] || null);
const pricingSubjectName = computed(() => pricingItem.value?.subjects.map(getSubjectName).join(", ") || "");
const singleSubject = ref(null);
const loading = ref(false);

/* =========================
   FULL PACKAGE MODEL (RESTORED)
   ========================= */
const form = ref({
    name: "",
    grade_id: null,     // ✔ MAIN PACKAGE GRADE
    subject_id: null,   // ✔ MAIN PACKAGE SUBJECT
    whole_package: true,
    group_in_my_courses: true,
    my_courses_group_name: '',
    base_price: 0,
    three_month_price: 0,
    six_month_price: 0,
    twelve_month_price: 0,
    three_month_discount_percent: 0,
    six_month_discount_percent: 0,
    twelve_month_discount_percent: 0,
    items: []
});

const wholeTermPrices = ref({});
const wholePackage = computed(() => form.value.subject_id == null && form.value.whole_package);

function setWholePackage(value) {
    if (value && !props.editPackage?.whole_package && Object.keys(wholeTermPrices.value).length === 0) {
        const current = pricingPackage();
        for (const term of packageTerms) {
            wholeTermPrices.value[term.key] = termPrice(current, term).final;
        }
    }
    form.value.whole_package = value;
}

const newItem = ref({
    price: 0,
    subjects: [],
    grade_id: null
});

/* =========================
   TOTAL
   ========================= */

/* =========================
   ITEM SAVE (ADD / EDIT)
   ========================= */
async function handleItemSave() {

    if (!form.value.grade_id) {
        await showAlert("Select package grade");
        return;
    }

    if (!newItem.value.subjects.length) {
        await showAlert("Select item subjects");
        return;
    }

    const payload = {
        ...(editingIndex.value !== null ? form.value.items[editingIndex.value] : emptySubjectPricing()),
        price: newItem.value.price,
        grade_id: newItem.value.grade_id,
        subjects: [...newItem.value.subjects],
        type: "subject"
    };

    if (editingIndex.value !== null) {
        form.value.items[editingIndex.value] = payload;
        editingIndex.value = null;
    } else {
        form.value.items.push(payload);
        pricingIndex.value = form.value.items.length - 1;
    }

    resetItem();
}

function selectSubject(id) {
    singleSubject.value = id;
    newItem.value.subjects = [id]; // FORCE SINGLE SUBJECT ONLY
}

/* =========================
   EDIT ITEM
   ========================= */
function loadItem(index) {
    pricingIndex.value = index;
    const item = form.value.items[index];

    newItem.value = {
        price: item.price,
        grade_id: item.grade_id,
        subjects: [...item.subjects]
    };

    singleSubject.value = item.subjects[0] || null;

    editingIndex.value = index;
}
/* =========================
   DELETE
   ========================= */
function removeItem(index) {
    form.value.items.splice(index, 1);
    if (pricingIndex.value === index) pricingIndex.value = form.value.items.length ? Math.min(index, form.value.items.length - 1) : null;
    else if (pricingIndex.value > index) pricingIndex.value--;
    if (editingIndex.value > index) editingIndex.value--;

    if (editingIndex.value === index) {
        resetItem();
    }
}

/* =========================
   RESET
   ========================= */
function resetItem() {
    newItem.value = {
        price: 0,
        subjects: [],
        grade_id: null
    };
    editingIndex.value = null;
}

/* =========================
   SUBMIT
   ========================= */
async function submit() {
    const payload = { ...form.value, whole_package: wholePackage.value };
    for (const term of packageTerms) {
        const key = term.key + '_price';
        const value = wholePackage.value ? wholeTermPrices.value[term.key] : payload[key];
        if (wholePackage.value && (value == null || value === '' || !Number.isFinite(Number(value)) || Number(value) < 0)) {
            await showAlert('Enter a total price for each package term.');
            return;
        }
        payload[key] = value === '' || value == null ? 0 : value;
    }
    if (!wholePackage.value && form.value.items.some(item => packageTerms.some(term => {
        const price = item[term.key + '_price'];
        const discount = item[term.key + '_discount_percent'];
        return (price != null && (!Number.isFinite(Number(price)) || Number(price) < 0))
            || (discount != null && (!Number.isFinite(Number(discount)) || Number(discount) < 0 || Number(discount) > 100));
    }))) {
        await showAlert('Enter valid subject term prices and discounts between 0 and 100%.');
        return;
    }
    loading.value = true;

    try {
        if (isEdit.value) {
            const res = await api.put(`/packages/update/${props.editPackage.id}`, payload);
            emit("saved", res.data);
        } else {
            const res = await api.post("/packages/store", payload);
            emit("saved", res.data);
        }
        await showAlert({
            title: "Saved",
            message: "Package saved successfully.",
        });
    } catch (e) {
        console.error(e);
        await showAlert({
            title: "Save Failed",
            message: Object.values(e.response?.data?.errors || {}).flat()[0] || "Could not save this package. Please try again.",
        });
    }
    finally {
        loading.value = false;
    }
}

/* =========================
   HELPERS
   ========================= */
function emptySubjectPricing() {
    return Object.fromEntries(packageTerms.flatMap(term => [[term.key + '_price', 0], [term.key + '_discount_percent', 0]]));
}

function pricingPackage() {
    return { ...form.value, items: form.value.items.map((item, index) => ({ ...item, id: index })) };
}

function selectedTermPrice(term) {
    return subjectTermPrice(pricingPackage(), { ...pricingItem.value, id: pricingIndex.value }, term);
}

function updateSubjectPricing(term, suffix, value) {
    const details = selectedTermPrice(term);
    if (pricingItem.value[term.key + '_price'] == null) {
        pricingItem.value[term.key + '_price'] = details.original;
        pricingItem.value[term.key + '_discount_percent'] = details.discount;
    }
    pricingItem.value[term.key + suffix] = value === '' ? 0 : Number(value);
}

function getSubjectName(id) {
    return subjects.value.find(s => s.id === id)?.name || id;
}

function getGradeName(id) {
    return grades.value.find(g => g.id === id)?.name || id;
}

/* =========================
   INIT EDIT MODE
   ========================= */
onMounted(async () => {
    if (props.editPackage) {

        form.value = {
            name: props.editPackage.name,
            grade_id: props.editPackage.grade_id,     // ✔ RESTORED
            subject_id: props.editPackage.subject_id, // ✔ RESTORED
            whole_package: Boolean(props.editPackage.whole_package),
            group_in_my_courses: props.editPackage.group_in_my_courses ?? true,
            my_courses_group_name: props.editPackage.my_courses_group_name ?? '',
            base_price: props.editPackage.base_price,
            three_month_price: Number(props.editPackage.three_month_price ?? props.editPackage.total_price ?? 0),
            six_month_price: Number(props.editPackage.six_month_price ?? 0),
            twelve_month_price: Number(props.editPackage.twelve_month_price ?? 0),
            three_month_discount_percent: Number(props.editPackage.three_month_discount_percent ?? 0),
            six_month_discount_percent: Number(props.editPackage.six_month_discount_percent ?? 0),
            twelve_month_discount_percent: Number(props.editPackage.twelve_month_discount_percent ?? 0),
            items: []
        };

        [...props.editPackage.items].sort((a, b) => a.id - b.id).forEach(i => {
            form.value.items.push({
                ...Object.fromEntries(packageTerms.flatMap(term => [[term.key + '_price', i[term.key + '_price'] ?? null], [term.key + '_discount_percent', i[term.key + '_discount_percent'] ?? null]])),
                price: i.price,
                grade_id: i.grade_id,
                subjects: [i.subject_id],
                type: "subject"
            });
        });
        if (props.editPackage.whole_package) {
            for (const term of packageTerms) wholeTermPrices.value[term.key] = form.value[term.key + '_price'];
        }
        if (form.value.items.length) pricingIndex.value = 0;
    }

    await cacheStore.fetchAllMetadata();
});
</script>

<style scoped>
.package-settings {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 285px), 1fr));
    gap: 12px 22px;
    margin: 4px 0 12px;
    padding: 11px 12px;
    border: 1px solid #414c70;
    border-radius: 13px;
    background: linear-gradient(140deg, #222941 0%, #1b2030 62%);
}
.course-config { min-width: 0; margin: 0; padding: 0; border: 0; }
.course-config legend {
    margin-bottom: 4px;
    padding: 0 0 0 8px;
    border-left: 3px solid #919dff;
    color: #f1f4ff;
    font-size: .85rem;
    font-weight: 700;
}
.course-config .radio {
    display: flex;
    align-items: center;
    gap: 8px;
    min-height: 44px;
    margin: 2px 0 0;
    padding: 3px 6px;
    border: 1px solid transparent;
    border-radius: 8px;
    color: #e2e8f0;
    cursor: pointer;
}
.course-config .radio:hover { background: #29314b; }
.course-config .radio:has(input:checked) {
    border-color: #707ccc;
    background: #30385d;
    color: #fff;
}
.course-config .radio:has(input:focus-visible) { outline: 2px solid #a5b4fc; outline-offset: 2px; }
.course-config .radio > span { display: block; min-width: 0; }
.course-config input[type="radio"] { flex: 0 0 auto; accent-color: #a3acff; }
.course-config strong { display: block; color: inherit; font-size: .82rem; line-height: 1.25; }
.course-config small { display: block; margin-top: 2px; color: #c1cbe5; font-size: .73rem; line-height: 1.25; }
.group-name-field {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1.05fr);
    align-items: center;
    gap: 8px;
    max-width: 430px;
    margin-top: 6px;
    padding: 3px 0 0 6px;
    border-top: 1px solid #3b4566;
}
.group-name-field .custom-label { color: #e0e6f9; font-weight: 600; }
.group-name-field .input {
    min-width: 0;
    min-height: 44px;
    border-color: #4b587f;
    border-radius: 8px;
    background: #171d2e;
    color: #f5f7ff;
}
.group-name-field .input::placeholder { color: #a4b0d1; }
.group-name-field .input:focus-visible { outline: 2px solid #a5b4fc; outline-offset: 2px; }
@media (max-width: 600px) {
    .group-name-field .input { font-size: 16px; }
}
.pricing-help { color: #cbd5e1; font-size: 0.8rem; margin-bottom: 0.75rem; }
.term-price-card { min-width: 0; padding: 12px; border: 1px solid #64748b; border-radius: 8px; }
.term-final { color: #cbd5e1; font-size: 0.85rem; }
.term-final strong { color: #fff; }
.package-actions-footer { justify-content: flex-end; margin-top: 16px; padding-top: 16px; border-top: 1px solid rgba(255, 255, 255, 0.1); }
.item-mini.editing { border-color: #818cf8; background: rgba(79, 70, 229, 0.18); }
.item-mini:focus-visible { outline: 2px solid #a5b4fc; outline-offset: 3px; }
@media (max-width: 768px) {
    .package-container > .is-flex { flex-wrap: wrap; gap: 12px; }
    .package-container > .is-flex > div:first-child { width: 100%; }
    .compact-card > .is-flex { flex-wrap: wrap; }
    .compact-card > .is-flex > div { flex: 1 1 100% !important; }
    .compact-card > .columns { flex-wrap: wrap; }
    .compact-card > .columns > .column { flex: none; width: 100%; }
}
.package-container {
    width: 100%;
    min-width: 0;
    margin: 0;
}

.package-container > .is-flex {
    flex-wrap: wrap;
    gap: 0.75rem;
}

/* =========================
   CARD
   ========================= */
.compact-card {
    display: flex;
    flex-direction: column;
    gap: 5px;
    border-radius: var(--app-radius);
}

.compact-card:hover {
    transform: none;
    background: var(--app-glass);
    border-color: var(--app-border);
    box-shadow: var(--app-shadow);
}

.package-actions {
    display: flex;
    align-items: center;
    gap: 8px;
}

.package-action-btn {
    min-width: 84px;
    height: 34px;
    padding: 0 14px;
    border: 1px solid transparent;
    border-radius: 8px;
    color: #fff;
    font-size: 0.8rem;
    font-weight: 700;
    cursor: pointer;
    transition: transform 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
}

.package-action-btn:disabled {
    cursor: not-allowed;
    opacity: 0.65;
}

.package-action-btn:not(:disabled):hover {
    transform: translateY(-1px);
}

.package-action-btn.is-primary-action {
    background: var(--app-primary-gradient);
    box-shadow: 0 10px 22px rgba(79, 70, 229, 0.28);
}

.package-action-btn.is-secondary {
    background: rgba(255, 255, 255, 0.08);
    border-color: rgba(255, 255, 255, 0.14);
    color: #cbd5e1;
}

/* =========================
   LABELS + INPUTS
   ========================= */
.custom-label {
    font-size: 0.7rem;
    color: #94a3b8;
    margin-bottom: 4px;
}

.custom-input {
    height: 34px !important;
    font-size: 0.8rem;
    padding: 6px 10px;
}

/* =========================
   DIVIDER
   ========================= */
.mini-divider {
    margin: 4px 0;
    /* Reduced from 0.5rem */
    border: none;
    border-top: 1px solid var(--app-border);
    opacity: 0.15;
}

.columns.mb-2 {
    margin-bottom: 0.01rem !important;
}

/* =========================
   SUBJECT SELECT PILLS
   ========================= */
.subjects-row {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    max-height: 120px;
    overflow-y: auto;
}

.subject-pill-glass {
    display: inline-flex;
    align-items: center;
    gap: 4px;

    padding: 3px 8px;
    border-radius: 999px;

    font-size: 0.65rem;
    color: #cbd5e1;

    background: var(--app-glass);
    border: 1px solid rgba(255, 255, 255, 0.08);

    cursor: pointer;
    user-select: none;

    transition: all 0.15s ease;

    flex: 0 0 auto;
}

.subject-pill-glass input {
    display: none;
}

.subject-pill-glass:hover {
    background: var(--app-inset);
    box-shadow: 0 12px 30px rgba(0, 0, 0, 0.45);
    border-color: rgba(255, 255, 255, 0.08);
}

.subject-pill-glass.is-active {
    background: rgba(79, 70, 229, 0.25);
    border-color: #4f46e5;
    color: #fff;
}

/* =========================
   SUMMARY LIST
   ========================= */
.items-mini {
    display: flex;
    flex-direction: row;
    /* Change from column to row */
    flex-wrap: wrap;
    /* Allow items to move to next line if space runs out */
    gap: 8px;
    /* Spacing between items */
}

/* =========================
   🔥 FIX: SINGLE ROW ITEM
   ========================= */
.item-mini {
    display: inline-flex;
    /* Use inline-flex for better fit */
    align-items: center;

    /* Remove width: 100% - this was forcing it to take the full line */
    width: auto;
    min-width: 200px;
    /* Optional: ensures a nice minimum width for each pill */

    padding: 6px 10px;
    border-radius: 10px;
    background: rgba(255, 255, 255, 0.03);
    border: 1px solid rgba(255, 255, 255, 0.06);
    gap: 10px;
    transition: transform 0.15s ease, box-shadow 0.15s ease;
}

.item-mini:hover {
    transform: translateY(-4px);
    background: var(--app-inset);
    box-shadow: 0 12px 30px rgba(0, 0, 0, 0.45);
    border-color: rgba(255, 255, 255, 0.08);
}

.item-mini .is-size-7 {
    line-height: 1;
    margin-top: 2px;
    color: #6366f1 !important;
    /* Indigo color to make it pop slightly */
}

/* PRICE LEFT */
.price {
    font-size: 0.75rem;
    font-weight: 600;
    color: #fff;

    flex: 0 0 auto;
    white-space: nowrap;
}

/* SUBJECTS MIDDLE (FORCE ONE ROW) */
.subjects {
    display: flex;
    align-items: center;
    gap: 4px;

    flex: 1;
    min-width: 0;

    flex-wrap: nowrap;
    /* 🔥 IMPORTANT */
    overflow-x: auto;
    overflow-y: hidden;

    white-space: nowrap;
}

/* hide scrollbar */
.subjects::-webkit-scrollbar {
    display: none;
}

/* tag */
.subjects .tag {
    font-size: 0.6rem;
    padding: 2px 6px;

    white-space: nowrap;
    flex: 0 0 auto;
}

/* DELETE BUTTON RIGHT */
.delete-btn {
    flex: 0 0 auto;

    width: 20px;
    height: 20px;

    display: flex;
    align-items: center;
    justify-content: center;

    font-size: 10px;

    border-radius: 6px;

    background: rgba(244, 63, 94, 0.12);
    color: #f43f5e;
    border: none;
}

.delete-btn:hover {
    background: #f43f5e;
    color: white;
}

/* =========================
   TOTAL BAR
   ========================= */
.total-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    font-size: 0.9rem;
    margin-top: 10px;
}

.duration-price-fields {
    display: grid;
    grid-template-columns: repeat(3, minmax(90px, 1fr));
    gap: 8px;
    flex: 1;
    width: 100%;
}

.duration-price-input {
    max-width: 150px;
}

.total-summary {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 12px;
    flex: 0 0 auto;
    padding: 9px 12px;
    border: 1px solid #fb7185;
    border-radius: 8px;
}

.total-summary span {
    color: #94a3b8;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    font-size: 0.75rem;
}

.total-summary strong {
    color: #fff;
    font-size: 1.1rem;
}

@media (max-width: 768px) {
    .compact-card > .columns {
        flex-wrap: wrap;
    }

    .compact-card > .columns > .column {
        flex: none;
        width: 100%;
    }

    .custom-input {
        font-size: 16px;
    }

    .total-bar {
        align-items: stretch;
        flex-direction: column;
    }

    .duration-price-fields {
        grid-template-columns: 1fr;
        max-width: none;
    }

    .duration-price-input {
        max-width: none;
    }
}

.section-title {
    font-size: 1rem;
    font-weight: 700;
    margin-bottom: 1rem;
    padding-bottom: 0.5rem;
    border-bottom: 2px solid;
    display: inline-block;
}

.package-title {
    color: #3b82f6;
    /* blue */
    border-bottom-color: #3b82f6;
}

.subject-title {
    color: #10b981;
    /* green */
    border-bottom-color: #10b981;
    margin-top: 0.75rem;
}

.list-title {
    color: #f59e0b;
    /* amber / warm orange */
    border-bottom-color: #f59e0b;
    margin-top: 0.75rem;
}

.price-title {
    color: #fb7185;
    border-bottom-color: #fb7185;
    margin-top: 0.75rem;
    margin-bottom: 0.25rem;
}
</style>
