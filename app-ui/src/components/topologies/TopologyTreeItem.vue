<script setup lang="ts">
import { ref, computed } from 'vue'
import SidebarMoreActions from '@/components/ui/SidebarMoreActions.vue'
import type { MoreActionsSection } from '@/components/ui/MoreActions.vue'
import type { TopologiesTreeNode, FolderItem, TopologyItem } from '@/types/topologies-page'
import { useExpandedFolders } from '@/composables/useExpandedFolders'

interface Props {
  item: TopologiesTreeNode
  level?: number
}

const props = withDefaults(defineProps<Props>(), {
  level: 0
})

const emit = defineEmits<{
  'select-topology': [topologyId: string, topologyName: string, versionId: string | undefined]
  'folder-action': [folderId: string, action: string]
  'topology-action': [topologyId: string, topologyName: string, action: string]
}>()

const { isFolderExpanded, setFolderExpanded } = useExpandedFolders()

const isExpanded = ref(
  props.item.type === 'folder'
    ? isFolderExpanded(props.item.id) || !!(props.item as FolderItem).isExpanded
    : false,
)

const topologyItem = computed(() => props.item.type === 'topology' ? props.item as TopologyItem : null)

// Draft (no published version) is muted gray, disabled (no published version enabled) is yellow, like Git status
const statusTextClass = computed(() => {
  switch (topologyItem.value?.status) {
    case 'draft': return 'text-gray-500 dark:text-gray-400'
    case 'disabled': return 'text-yellow-700 dark:text-[#c8a878]'
    default: return 'text-gray-700 dark:text-gray-300'
  }
})

const statusHint = computed(() => {
  switch (topologyItem.value?.status) {
    case 'draft': return 'Draft: no version is published'
    case 'disabled': return 'Disabled: no published version is enabled'
    default: return undefined
  }
})

const toggleFolder = () => {
  if (props.item.type !== 'folder') return
  isExpanded.value = !isExpanded.value
  setFolderExpanded(props.item.id, isExpanded.value)
}

const handleSelectTopology = () => {
  if (props.item.type === 'topology') {
    // A topology with several versions opens its default one (the running version, else the highest)
    const versionId = (topologyItem.value?.versionCount ?? 1) > 1 ? topologyItem.value?.defaultVersionId : undefined
    emit('select-topology', props.item.id, props.item.name, versionId)
  }
}

const emitTopologyAction = (action: string) => {
  if (props.item.type === 'topology') {
    emit('topology-action', props.item.id, props.item.name, action)
  }
}

const topologyActionsSections = computed<MoreActionsSection[]>(() => [
  {
    items: [
      { type: 'button', label: 'Edit', onClick: () => emitTopologyAction('edit') },
      { type: 'button', label: 'Move', onClick: () => emitTopologyAction('move') },
    ],
  },
  {
    items: [
      {
        type: 'button',
        label: 'Delete',
        class: 'text-red-600 hover:bg-gray-100 dark:text-red-500 dark:hover:bg-gray-600 dark:hover:text-red-400',
        onClick: () => emitTopologyAction('delete'),
      },
    ],
  },
])
</script>

<template>
  <!-- Folder Item -->
  <div v-if="item.type === 'folder'">
    <div class="group flex items-center gap-1">
      <button
        type="button"
        @click="toggleFolder"
        class="flex-1 flex items-center gap-2 px-2 py-1.5 rounded-sm text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700"
      >
        <svg
          :class="[
            'w-3 h-3 shrink-0 transition-transform duration-200',
            isExpanded ? 'rotate-90' : ''
          ]"
          aria-hidden="true"
          xmlns="http://www.w3.org/2000/svg"
          width="24"
          height="24"
          fill="none"
          viewBox="0 0 24 24"
        >
          <path
            stroke="currentColor"
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke-width="2"
            d="m9 5 5 7-5 7"
          />
        </svg>
        <span class="truncate flex-1 text-left">{{ item.name }}</span>
      </button>
      <div class="shrink-0 opacity-0 group-hover:opacity-100 transition-opacity">
        <button
          type="button"
          :id="`folderActionsButton-${item.id}`"
          :data-dropdown-toggle="`folderActionsDropdown-${item.id}`"
          title="Folder actions"
          class="inline-flex items-center rounded-lg p-1 text-center text-sm font-medium text-gray-500 hover:bg-gray-200 hover:text-gray-900 focus:outline-hidden dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-white"
        >
          <svg
            class="w-4 h-4"
            aria-hidden="true"
            xmlns="http://www.w3.org/2000/svg"
            fill="none"
            viewBox="0 0 24 24"
          >
            <path
              stroke="currentColor"
              stroke-linecap="round"
              stroke-width="2"
              d="M6 12h.01m6 0h.01m5.99 0h.01"
            />
          </svg>
          <span class="sr-only">Actions</span>
        </button>
      </div>
    </div>
    <div v-show="isExpanded" class="pl-6">
      <div class="space-y-1 mt-1">
        <TopologyTreeItem
          v-for="child in item.children"
          :key="child.id"
          :item="child"
          :level="level + 1"
          @select-topology="(id, name, versionId) => emit('select-topology', id, name, versionId)"
          @folder-action="(id, action) => emit('folder-action', id, action)"
          @topology-action="(id, name, action) => emit('topology-action', id, name, action)"
        />
      </div>
    </div>
  </div>

  <!-- Topology Item -->
  <div v-else class="group flex items-center gap-1">
    <button
      type="button"
      @click="handleSelectTopology"
      :title="statusHint"
      :class="[
        'flex-1 min-w-0 flex items-center gap-2 px-2 py-1.5 rounded-sm text-sm hover:bg-gray-100 dark:hover:bg-gray-700',
        statusTextClass,
      ]"
    >
      <svg
        class="w-4 h-4 shrink-0"
        aria-hidden="true"
        height="24px"
        viewBox="0 -960 960 960"
        width="24px"
        fill="currentColor"
        xmlns="http://www.w3.org/2000/svg"
      >
        <path
          d="M600-120v-120H440v-400h-80v120H80v-320h280v120h240v-120h280v320H600v-120h-80v320h80v-120h280v320H600Z"
        />
      </svg>
      <span class="truncate">{{ item.name }}</span>
      <template v-if="statusHint">
        <span aria-hidden="true" class="ml-auto w-1.5 h-1.5 shrink-0 rounded-full bg-current" />
        <span class="sr-only">({{ statusHint }})</span>
      </template>
    </button>
    <div class="shrink-0 opacity-0 group-hover:opacity-100 transition-opacity">
      <SidebarMoreActions
        :id="`topology-actions-${item.id}`"
        :sections="topologyActionsSections"
        placement="bottom-end"
        width="w-40"
      />
    </div>
  </div>
</template>
