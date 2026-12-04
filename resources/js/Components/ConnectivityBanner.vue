<script setup lang="ts">
// Connectivity banner (F12.6, E12.5): a red strip while the browser
// reports itself offline. It says nothing about the server — only that
// this device cannot reach the network right now, so submissions will
// wait for a retry.
import { useConnectivity } from "../composables/useConnectivity";

const { isOnline } = useConnectivity();
</script>

<template>
    <div
        v-if="!isOnline"
        class="bg-red-700 px-4 py-2 text-center text-sm font-semibold text-white"
        role="alert"
    >
        {{ $t("connectivity.offline_banner") }}
    </div>
</template>
