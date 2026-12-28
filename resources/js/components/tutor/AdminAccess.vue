<template>
    <section class="panel">
        <h2>Admin Panel</h2>
        <p v-if="loading" role="status">Loading accounts…</p>
        <template v-else-if="!selected">
            <label for="account-search">Find an account</label>
            <input id="account-search" v-model.trim="search" type="search" placeholder="Search by name or email" autocomplete="off" />
            <div class="results">
                <button v-for="account in matches" :key="account.id" type="button" class="account" @click="edit(account)">
                    <span><strong>{{ account.name }}</strong><small>{{ account.email }}</small></span>
                    <span class="role">{{ account.role }}</span>
                </button>
                <p v-if="!matches.length && !error">No other accounts found.</p>
            </div>
            <button v-if="error" type="button" class="link" @click="load">Try again</button>
        </template>
        <form v-else @submit.prevent="save">
            <div class="account">
                <span><strong>{{ selected.name }}</strong><small>{{ selected.email }}</small></span>
                <button type="button" class="link" :disabled="saving" @click="back">Change account</button>
            </div>
            <label for="account-role">Role</label>
            <select id="account-role" v-model="role" :disabled="saving" @change="clearStatus">
                <option value="student">Student</option>
                <option value="tutor">Tutor</option>
                <option value="admin">Admin</option>
            </select>
            <template v-if="role === 'tutor'">
                <h3>Tutor Space tools <small>{{ enabled.length }} of {{ keys.length }} enabled</small></h3>
                <div class="groups">
                    <fieldset v-for="group in sections" :key="group.id" :disabled="saving">
                        <legend>{{ group.label }}</legend>
                        <label v-for="tool in group.items" :key="tool.key">
                            <input v-model="enabled" type="checkbox" :value="tool.key" @change="clearStatus" />
                            {{ tool.label }}
                        </label>
                    </fieldset>
                </div>
            </template>
            <p v-else-if="role === 'admin'">Admins can use every tool and manage other accounts’ roles and access.</p>
            <p v-else>Students have no access to Tutor Space.</p>
            <p v-if="role !== selected.role">Changing this role will sign the account out.</p>
            <div class="actions">
                <button class="save" :disabled="!dirty || saving">{{ saving ? 'Saving…' : 'Save changes' }}</button>
                <span v-if="saved" role="status">Changes saved</span>
            </div>
        </form>
        <p v-if="error" role="alert">{{ error }}</p>
    </section>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import api from '../../api';

const props = defineProps({ sections: { type: Array, required: true } });
const keys = computed(() => props.sections.flatMap(section => section.items.map(tool => tool.key)));
const accounts = ref([]), search = ref(''), selected = ref(null);
const loading = ref(true), saving = ref(false), saved = ref(false), error = ref('');
const role = ref(''), enabled = ref([]);
const matches = computed(() => {
    const query = search.value.toLowerCase();
    return accounts.value.filter(account => (account.name + ' ' + account.email).toLowerCase().includes(query));
});
function toolsFor(account) {
    return account.role === 'tutor' ? account.tutor_tools ?? keys.value : [];
}
const dirty = computed(() => role.value !== selected.value.role || (role.value === 'tutor'
    && keys.value.some(key => enabled.value.includes(key) !== toolsFor(selected.value).includes(key))));

function clearStatus() {
    saved.value = false;
    error.value = '';
}
async function load() {
    loading.value = true;
    clearStatus();
    try {
        accounts.value = (await api.get('/admin/account-roles')).data.accounts;
    } catch {
        error.value = 'Could not load accounts.';
    } finally {
        loading.value = false;
    }
}
function edit(account) {
    clearStatus();
    selected.value = account;
    role.value = account.role;
    enabled.value = [...toolsFor(account)];
}
function back() {
    if (dirty.value && !window.confirm('Discard unsaved changes?')) return;
    clearStatus();
    selected.value = null;
}
async function save() {
    if (!dirty.value || saving.value) return;
    const account = selected.value;
    if (role.value === 'admin' && !window.confirm('Give ' + account.email + ' full admin access?')) return;
    saving.value = true;
    clearStatus();
    try {
        const { data } = await api.put('/admin/account-roles/' + account.id, {
            role: role.value, previous_role: account.role, tutor_tools: role.value === 'tutor' ? enabled.value : [],
        });
        Object.assign(account, data.account);
        edit(account);
        saved.value = true;
    } catch (e) {
        error.value = e.response?.data?.message || 'Could not save changes. Please try again.';
    } finally {
        saving.value = false;
    }
}
onMounted(load);
</script>

<style scoped>
.panel { max-width: 800px; padding: clamp(16px, 3vw, 28px); border-radius: var(--app-radius); border: 1px solid var(--app-border); background: var(--app-glass); color: var(--app-text); }
h2 { margin: 0 0 20px; font-size: 1.35rem; font-weight: 700; }
h3, .account, .actions { display: flex; gap: 10px; align-items: center; justify-content: space-between; flex-wrap: wrap; }
h3 { margin: 20px 0 10px; font-weight: 600; }
small, p { display: block; font-size: .84rem; color: var(--app-muted); margin-top: 4px; font-weight: 400; }
button, input, select { font: inherit; color: inherit; }
button { border: none; background: none; cursor: pointer; }
button:disabled { opacity: .55; cursor: default; }
label, legend { font-size: .89rem; font-weight: 600; }
input[type=search], select { display: block; box-sizing: border-box; width: 100%; padding: 10px 12px; margin: 6px 0 14px; background: #111c32; border: 1px solid #475569; border-radius: 9px; }
.results { max-height: 52vh; overflow: auto; }
.account { width: 100%; text-align: left; padding: 12px 8px; box-sizing: border-box; border-bottom: 1px solid var(--app-border); overflow-wrap: anywhere; }
form .account { padding: 0 0 14px; margin-bottom: 14px; }
button.account:hover, fieldset label:hover { background: rgba(129,140,248,.1); }
.role, .link, legend { color: #c7d2fe; font-size: .86rem; }
.role { text-transform: capitalize; }
.link { text-decoration: underline; padding: 6px 0; }
.groups { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 235px), 1fr)); gap: 12px; }
fieldset { min-width: 0; padding: 8px 12px; margin: 0; border: 1px solid var(--app-border); border-radius: 12px; }
fieldset label { display: flex; align-items: center; gap: 10px; min-height: 39px; font-weight: 400; cursor: pointer; }
input[type=checkbox] { width: 18px; height: 18px; accent-color: #818cf8; }
.actions { margin-top: 18px; justify-content: flex-start; color: #86efac; }
.save { padding: 11px 18px; border-radius: 9px; background: #4f46e5; color: white; font-weight: 600; }
[role=alert] { color: #fca5a5; margin-top: 12px; }
</style>
