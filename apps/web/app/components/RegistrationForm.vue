<script setup lang="ts">
/**
 * Employee or business sign-up: email and password with an emailed code, contact details,
 * a texted code for the mobile number, then a signature. Posts to Laravel as before.
 */
const props = defineProps<{ kind: 'employee' | 'business' }>();

const api = useLaravel();
const { guard, body: guarded } = usePublicForm();
const step = ref(1);
const busy = ref(false);
const error = ref('');
const notice = ref('');

const account = reactive({ email: '', password: '', emailotp: '' });
const details = reactive({ firstName: '', lastName: '', businessName: '', cinNumber: '', taxNumber: '', street: '', city: '', country: 'India', pin: '', mobile: '' });
const otp = ref('');
const signature = ref('');
const emailSent = ref(false);
const agreed = ref(false);

// The agreement they accept, with its version so the server knows which text it was.
const { data: agreement, refresh: reloadAgreement } = await useAsyncData('agreement', () => api<{ version: string; title: string; clauses: { key: string; title: string; text: string }[] }>('/api/agreement'));

// The site's published terms and privacy policy, linked at the last step and recorded with the sign-up.
const { data: legal } = await useAsyncData('legal:list', () => api<{ slug: string; title: string }[]>('/api/legal').catch(() => []), { default: () => [] });
const siteTerms = computed(() => legal.value.filter((d) => d.slug === 'terms' || d.slug === 'privacy'));

const countryNames = countries.map((c: { name: string }) => c.name).sort();
const emailOk = computed(() => /.+@.+\..+/.test(account.email));

onMounted(ensureCsrfCookie);

async function post<T = unknown>(url: string, body: Record<string, unknown>) {
    await ensureCsrfCookie();
    return api<T>(url, { method: 'POST', body });
}

async function run(action: () => Promise<void>) {
    error.value = '';
    notice.value = '';
    busy.value = true;
    try {
        await action();
    } catch (e: any) {
        error.value = errorText(e);
    } finally {
        busy.value = false;
    }
}

const sendEmailCode = () => run(async () => {
    await post('/sendemail', await guarded({ email: account.email }));
    emailSent.value = true;
    notice.value = `We sent a code to ${account.email}.`;
});

const checkEmailCode = () => run(async () => {
    const res = await post<{ validated: boolean }>('/validateemail', { emailotp: account.emailotp });
    if (!res.validated) throw { data: { message: 'That code is not right, or it has expired.' } };
    step.value = 2;
});

const sendMobileCode = () => run(async () => {
    await post('/sendotp', await guarded({ mobile: details.mobile }));
    step.value = 3;
    notice.value = `We sent a code to ${details.mobile}.`;
});

const checkMobileCode = () => run(async () => {
    const res = await post<{ validated?: boolean } | string>('/validateotp', { mobile: details.mobile, otp: otp.value });
    if (typeof res === 'string' || !res.validated) throw { data: { message: 'That code is not right.' } };
    step.value = 4;
});

const submit = () => run(async () => {
    const body: Record<string, unknown> = {
        firstName: details.firstName, lastName: details.lastName, email: account.email, password: account.password,
        country: details.country, mobile: details.mobile, street: details.street, city: details.city, pin: details.pin, signature: signature.value,
        agree: agreed.value, agreement_version: agreement.value?.version,
    };
    if (props.kind === 'business') Object.assign(body, { businessName: details.businessName, cinNumber: details.cinNumber, taxNumber: details.taxNumber });

    try {
        await post(props.kind === 'business' ? '/businessregistration' : '/employeeregistration', await guarded(body));
    } catch (e: any) {
        // The agreement was changed while they were signing up: show the new text and ask again.
        if (e?.status === 409) {
            agreed.value = false;
            await reloadAgreement();
        }
        throw e;
    }
    window.location.href = props.kind === 'business' ? '/businessproject' : '/employeeproject';
});
</script>

<style scoped>
.cms-agreement { max-height: 320px; overflow-y: auto; border: 1px solid rgba(0, 0, 0, 0.15); border-radius: 6px; padding: 12px 16px; }
</style>

<template>
    <v-container class="py-10" style="max-width: 760px">
        <h1 class="text-h4 mb-2">{{ kind === 'business' ? 'Business registration' : 'Employee sign up' }}</h1>
        <p class="mb-6 text-medium-emphasis">Please fill in the form below. Your account is checked by our team before you can sign in.</p>

        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-4">{{ error }}</v-alert>
        <v-alert v-if="notice" type="info" variant="tonal" density="compact" class="mb-4">{{ notice }}</v-alert>

        <v-card class="pa-4">
            <div class="text-overline mb-2">Step {{ step }} of 4</div>

            <HoneypotField v-model="guard.website" />
            <template v-if="step === 1">
                <h2 class="text-h6 mb-4">Your account</h2>
                <v-text-field v-model="account.email" label="Email" type="email" autocomplete="email" variant="outlined" />
                <v-text-field v-model="account.password" label="Password (at least 8 characters)" type="password" autocomplete="new-password" variant="outlined" />
                <v-btn :disabled="!emailOk || busy" variant="tonal" class="mb-4" @click="sendEmailCode">{{ emailSent ? 'Send the code again' : 'Send me a code' }}</v-btn>
                <v-text-field v-if="emailSent" v-model="account.emailotp" label="Six-digit code from the email" autocomplete="one-time-code" inputmode="numeric" variant="outlined" />
                <div class="d-flex"><v-spacer /><v-btn color="primary" variant="flat" :loading="busy" :disabled="!emailSent || !account.emailotp || account.password.length < 8" @click="checkEmailCode">Next</v-btn></div>
            </template>

            <template v-else-if="step === 2">
                <h2 class="text-h6 mb-4">Your details</h2>
                <v-row>
                    <v-col cols="12" sm="6"><v-text-field v-model="details.firstName" label="First name" variant="outlined" /></v-col>
                    <v-col cols="12" sm="6"><v-text-field v-model="details.lastName" label="Last name" variant="outlined" /></v-col>
                </v-row>
                <template v-if="kind === 'business'">
                    <v-text-field v-model="details.businessName" label="Business name" variant="outlined" />
                    <v-row>
                        <v-col cols="12" sm="6"><v-text-field v-model="details.cinNumber" label="CIN number" variant="outlined" /></v-col>
                        <v-col cols="12" sm="6"><v-text-field v-model="details.taxNumber" label="Tax number (VAT/GST)" variant="outlined" /></v-col>
                    </v-row>
                </template>
                <v-text-field v-model="details.street" label="Street" variant="outlined" />
                <v-row>
                    <v-col cols="12" sm="6"><v-text-field v-model="details.city" label="City" variant="outlined" /></v-col>
                    <v-col cols="12" sm="6"><v-text-field v-model="details.pin" label="Postal code" variant="outlined" /></v-col>
                </v-row>
                <v-autocomplete v-model="details.country" :items="countryNames" label="Country" variant="outlined" />
                <v-text-field v-model="details.mobile" label="Mobile number (digits only)" inputmode="numeric" variant="outlined" />
                <div class="d-flex">
                    <v-btn variant="text" @click="step = 1">Back</v-btn>
                    <v-spacer />
                    <v-btn color="primary" variant="flat" :loading="busy" :disabled="!details.firstName || !/^[0-9]{6,15}$/.test(details.mobile)" @click="sendMobileCode">Send a code to my mobile</v-btn>
                </div>
            </template>

            <template v-else-if="step === 3">
                <h2 class="text-h6 mb-4">Confirm your mobile number</h2>
                <v-text-field v-model="otp" label="Code from the text message" inputmode="numeric" variant="outlined" />
                <div class="d-flex">
                    <v-btn variant="text" @click="step = 2">Back</v-btn>
                    <v-spacer />
                    <v-btn color="primary" variant="flat" :loading="busy" :disabled="!otp" @click="checkMobileCode">Next</v-btn>
                </div>
            </template>

            <template v-else>
                <h2 class="text-h6 mb-2">{{ agreement?.title || 'Agreement' }}</h2>
                <p class="mb-3">Please read the agreement before you sign. Your signature is added to it once your account is approved, and we email you a copy.</p>
                <div class="cms-agreement mb-3" tabindex="0" aria-label="Agreement text">
                    <section v-for="c in agreement?.clauses ?? []" :key="c.key" class="mb-3">
                        <h3 class="text-subtitle-1 font-weight-bold">{{ c.title }}</h3>
                        <p style="white-space: pre-line">{{ c.text }}</p>
                    </section>
                    <p v-if="!agreement?.clauses?.length">The agreement could not be loaded. Please try again later.</p>
                </div>
                <v-checkbox v-model="agreed" :disabled="!agreement?.clauses?.length" hide-details label="I have read the agreement and accept it." class="mb-2" />
                <p v-if="siteTerms.length" class="text-body-2 mb-4">
                    By creating an account you also accept our
                    <template v-for="(d, i) in siteTerms" :key="d.slug"><NuxtLink :to="`/legal/${d.slug}`" target="_blank">{{ d.title }}</NuxtLink>{{ i < siteTerms.length - 1 ? ' and ' : '.' }}</template>
                </p>
                <p class="mb-4">Sign below with your mouse or finger.</p>
                <ClientOnly><SignaturePad v-model="signature" /></ClientOnly>
                <div class="d-flex mt-4">
                    <v-btn variant="text" @click="step = 3">Back</v-btn>
                    <v-spacer />
                    <v-btn color="primary" variant="flat" :loading="busy" :disabled="!signature || !agreed" @click="submit">Create my account</v-btn>
                </div>
            </template>
        </v-card>
        <p class="mt-6">Already have an account? <NuxtLink to="/login">Sign in</NuxtLink></p>
    </v-container>
</template>
