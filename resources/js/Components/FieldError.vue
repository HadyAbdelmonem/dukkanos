<script setup lang="ts">
// Inline validation error under a field (Batch D): renders the
// server message for exactly this field, nothing when clean.
defineProps<{ message?: string }>();
</script>

<template>
    <p v-if="message" class="mt-1 text-sm text-red-600" role="alert">{{ message }}</p>
</template>
