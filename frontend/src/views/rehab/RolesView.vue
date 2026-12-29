<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div><h1 class="page-title">Roles & permissions</h1><p class="page-sub">Build roles like Accountant or Counselor. Staff see only the sections ticked here.</p></div>
      <Button label="New role" icon="pi pi-plus" @click="edit()" />
    </div>
    <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4">
      <div v-for="r in roles" :key="r.id" class="card card-pad flex flex-col">
        <div class="flex items-start justify-between gap-3">
          <div><div class="font-semibold text-slate-900 flex items-center gap-2"><i :class="['pi', r.is_system ? 'pi-crown text-amber-500' : 'pi-shield text-teal-600']" /> {{ r.name }}</div>
            <div class="text-xs text-slate-500 mt-1">{{ r.users_count }} staff · {{ r.is_system ? 'all permissions' : `${r.permissions.length} permissions` }}</div></div>
          <div v-if="!r.is_system" class="flex"><Button icon="pi pi-pencil" text rounded @click="edit(r)" /><Button icon="pi pi-trash" text rounded severity="danger" @click="remove(r)" /></div>
        </div>
        <div class="mt-4 flex flex-wrap gap-1.5">
          <span v-for="g in groupsFor(r)" :key="g" class="chip bg-teal-50 text-teal-800">{{ g }}</span>
          <span v-if="!groupsFor(r).length" class="text-xs text-slate-400">No access yet</span>
        </div>
      </div>
    </div>

    <Dialog v-model:visible="show" modal :header="form.id ? `Edit role: ${form.name}` : 'New role'" :style="{ width: '820px' }" :breakpoints="{ '880px': '96vw' }">
      <div class="space-y-5">
        <Field label="Role name *" :error="errors.name"><InputText v-model="form.name" placeholder="e.g. Accountant" /></Field>
        <div class="flex flex-wrap gap-2 items-center"><span class="text-xs text-slate-500 mr-1">Quick start:</span>
          <Button v-for="t in templates" :key="t.name" :label="t.name" size="small" severity="secondary" outlined @click="applyTemplate(t)" /></div>
        <div class="grid sm:grid-cols-2 gap-4">
          <div v-for="(g, key) in catalogue" :key="key" class="rounded-xl border border-slate-200 p-4">
            <label class="flex items-center gap-2 font-medium text-slate-800 mb-2"><Checkbox :modelValue="allIn(g)" binary @update:modelValue="(v) => toggleGroup(g, v)" /> {{ g.label }}</label>
            <label v-for="(text, perm) in g.permissions" :key="perm" class="flex items-start gap-2 py-1 text-sm text-slate-600 pl-6">
              <Checkbox v-model="form.permissions" :value="perm" class="mt-0.5" /> <span>{{ text }}</span></label>
          </div>
        </div>
        <p v-if="errors.permissions" class="field-error">{{ errors.permissions[0] }}</p>
      </div>
      <template #footer><Button label="Cancel" text severity="secondary" @click="show = false" /><Button label="Save role" icon="pi pi-check" :loading="busy" @click="save" /></template>
    </Dialog>
  </div>
</template>
<script setup>
import { onMounted, reactive, ref } from 'vue'
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import Checkbox from 'primevue/checkbox'
import { useToast } from 'primevue/usetoast'
import { useConfirm } from 'primevue/useconfirm'
import Field from '@/components/Field.vue'
import http from '@/api/http'
const toast = useToast(); const confirm = useConfirm()
const roles = ref([]); const catalogue = ref({}); const show = ref(false); const busy = ref(false); const errors = ref({})
const form = reactive({ id: null, name: '', permissions: [] })
const templates = [
  { name: 'Accountant', permissions: ['accounts.view', 'accounts.manage', 'expenses.view', 'expenses.manage'] },
  { name: 'Counselor', permissions: ['patients.view'] },
  { name: 'Registration / Reception', permissions: ['patients.view', 'patients.manage'] },
  { name: 'Programme Coordinator', permissions: ['patients.view', 'patients.manage', 'accounts.view'] },
  { name: 'Warden', permissions: ['patients.view'] },
]
async function load() { const r = (await http.get('/roles')).data; roles.value = r.roles; catalogue.value = r.catalogue }
function groupsFor(r) { return Object.values(catalogue.value).filter((g) => Object.keys(g.permissions).some((p) => r.permissions.includes(p))).map((g) => g.label) }
const allIn = (g) => Object.keys(g.permissions).every((p) => form.permissions.includes(p))
function toggleGroup(g, v) { const keys = Object.keys(g.permissions); form.permissions = v ? [...new Set([...form.permissions, ...keys])] : form.permissions.filter((p) => !keys.includes(p)) }
function applyTemplate(t) { if (!form.name) form.name = t.name; form.permissions = [...t.permissions] }
function edit(r = null) { errors.value = {}; Object.assign(form, r ? { id: r.id, name: r.name, permissions: [...r.permissions] } : { id: null, name: '', permissions: [] }); show.value = true }
async function save() {
  busy.value = true; errors.value = {}
  try { const r = form.id ? await http.put(`/roles/${form.id}`, form) : await http.post('/roles', form); toast.add({ severity: 'success', summary: 'Saved', detail: r.message, life: 3500 }); show.value = false; load() }
  catch (e) { errors.value = e.errors } finally { busy.value = false }
}
function remove(r) {
  confirm.require({ header: `Delete role "${r.name}"?`, message: 'Staff must be moved to another role first.', acceptProps: { label: 'Delete', severity: 'danger' }, rejectProps: { label: 'Cancel', text: true, severity: 'secondary' },
    accept: async () => { try { await http.delete(`/roles/${r.id}`); load() } catch (e) { toast.add({ severity: 'warn', summary: 'Not deleted', detail: e.message, life: 5000 }) } } })
}
onMounted(load)
</script>
