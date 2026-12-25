<script setup lang="ts">
import { useDisplay } from 'vuetify';

const { message } = useBuilder();
const { mdAndUp } = useDisplay();
const open = computed({ get: () => !!message.value, set: (v) => { if (!v) message.value = null; } });
</script>

<template>
    <v-snackbar v-model="open" :color="message?.color" timeout="4000" :location="mdAndUp ? 'bottom right' : 'bottom'">{{ message?.text }}</v-snackbar>
</template>
