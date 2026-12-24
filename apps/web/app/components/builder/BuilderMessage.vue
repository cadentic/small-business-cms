<script setup lang="ts">
const { message } = useBuilder();
const open = computed({ get: () => !!message.value, set: (v) => { if (!v) message.value = null; } });
</script>

<template>
    <v-snackbar v-model="open" :color="message?.color" timeout="4000" location="bottom right">{{ message?.text }}</v-snackbar>
</template>
