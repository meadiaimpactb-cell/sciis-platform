<script setup lang="ts">
/** Up, down and delete for one row of an editable list. */
defineProps<{ index: number; count: number; /** what the row is, for the delete button's name */ name?: string }>()
defineEmits<{ move: [by: -1 | 1]; remove: [] }>()
</script>

<template>
  <div class="flex gap-1">
    <AppButton size="sm" variant="ghost" icon :disabled="index === 0" :aria-label="$t('admin.content.hero.moveUp')" @click="$emit('move', -1)"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 15l-6-6-6 6" /></svg></AppButton>
    <AppButton size="sm" variant="ghost" icon :disabled="index === count - 1" :aria-label="$t('admin.content.hero.moveDown')" @click="$emit('move', 1)"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg></AppButton>
    <AppButton size="sm" variant="ghost" icon class="!text-danger hover:!bg-danger/10" :aria-label="name ? `${$t('common.delete')}: ${name}` : $t('common.delete')" @click="$emit('remove')"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg></AppButton>
  </div>
</template>
