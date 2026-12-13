<template>
    <VChart :option="option" :init-options="initOptions" autoresize aria-hidden="true"
        @click="event => emit('point-click', event.dataIndex)" />
</template>

<script setup>
import VChart from 'vue-echarts'
import { use } from 'echarts/core'
import { BarChart, LineChart } from 'echarts/charts'
import { GridComponent, TooltipComponent } from 'echarts/components'
import { SVGRenderer } from 'echarts/renderers'

use([BarChart, LineChart, GridComponent, TooltipComponent, SVGRenderer])

defineProps({ option: { type: Object, required: true } })
const emit = defineEmits(['point-click'])
const initOptions = { renderer: 'svg' }
</script>
