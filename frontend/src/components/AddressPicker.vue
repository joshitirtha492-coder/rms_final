<template>
  <div class="grid sm:grid-cols-2 lg:grid-cols-5 gap-3">
    <Field label="Province"><Select v-model="model[k('province')]" :options="provinces" placeholder="Province" filter showClear @change="clearFrom('district')" /></Field>
    <Field label="District"><Select v-model="model[k('district')]" :options="districts" placeholder="District" filter showClear :disabled="!model[k('province')]" @change="clearFrom('local_level_code')" /></Field>
    <Field label="Local level"><Select v-model="model[k('local_level_code')]" :options="locals" optionLabel="name" optionValue="code" placeholder="Municipality" filter showClear :disabled="!model[k('district')]" @change="clearFrom('ward_number')" /></Field>
    <Field label="Ward"><Select v-model="model[k('ward_number')]" :options="wards" placeholder="Ward" :disabled="!model[k('local_level_code')]" /></Field>
    <Field label="Tole / village"><InputText v-model="model[k('tole')]" placeholder="Tole" :name="k('tole') + '_field'" autocomplete="new-password" /></Field>
    <p v-if="error" class="field-error sm:col-span-2 lg:col-span-5 -mt-1">{{ Array.isArray(error) ? error[0] : error }}</p>
  </div>
</template>
<script setup>
import { computed } from 'vue'
import Select from 'primevue/select'
import InputText from 'primevue/inputtext'
import Field from '@/components/Field.vue'
import units from '@/data/nepal-address.json'
// `model` is the parent's reactive form object; fields are written in place.
const props = defineProps({ model: { type: Object, required: true }, prefix: { type: String, default: '' }, error: [String, Array] })
const k = (name) => props.prefix + name
const chain = ['district', 'local_level_code', 'ward_number']
function clearFrom(name) { chain.slice(chain.indexOf(name)).forEach((n) => { props.model[k(n)] = null }) }
const provinces = [...new Set(units.map((u) => u[0]))]
const districts = computed(() => [...new Set(units.filter((u) => u[0] === props.model[k('province')]).map((u) => u[1]))])
const locals = computed(() => units.filter((u) => u[0] === props.model[k('province')] && u[1] === props.model[k('district')]).map((u) => ({ name: u[2], code: u[3] })))
const wards = computed(() => { const u = units.find((x) => x[3] === props.model[k('local_level_code')]); return u ? Array.from({ length: u[4] }, (_, i) => i + 1) : [] })
</script>
