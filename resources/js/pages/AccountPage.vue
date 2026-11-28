<!-- The logged-in admin's own account: profile, password, two-factor authentication, other browsers and deletion. -->
<script setup lang="ts">
import { Copy, KeyRound, ShieldCheck, ShieldOff } from 'lucide-vue-next';
import { computed, nextTick, onMounted, reactive, ref } from 'vue';
import AppButton from '@/components/AppButton.vue';
import AppPasswordInput from '@/components/AppPasswordInput.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { inputClasses } from '@/fields/styles';
import { ApiError, api } from '@/lib/api';
import { t } from '@/lib/i18n';
import { icon } from '@/lib/icons';
import { showNotice, userName } from '@/lib/state';
import NotFoundPage from '@/pages/NotFoundPage.vue';
import type { Account, AccountResult, TwoFactorResult, TwoFactorSetup } from '@/types';

type Errors = Record<string, string[]>;
type PasswordAction = 'other-browsers' | 'delete' | 'two-factor-on' | 'two-factor-off' | 'recovery-codes';

const isEnabled = window.AdminConfig.accountEnabled;
const account = ref<Account | null>(null);
const loadError = ref<string | null>(null);

const profile = reactive({ name: '', email: '', current_password: '' });
const profileErrors = ref<Errors>({});
const isSavingProfile = ref(false);

const password = reactive({ current_password: '', password: '', password_confirmation: '' });
const passwordErrors = ref<Errors>({});
const isSavingPassword = ref(false);

const pendingAction = ref<PasswordAction | null>(null);
const confirmPassword = ref('');
const confirmError = ref<string | null>(null);
const isConfirming = ref(false);

const twoFactorSetup = ref<TwoFactorSetup | null>(null);
const twoFactorCode = ref('');
const twoFactorError = ref<string | null>(null);
const isConfirmingTwoFactor = ref(false);
const isResendingCode = ref(false);
/** Recovery codes just made, shown once until the admin says they saved them. */
const recoveryCodes = ref<string[] | null>(null);
/** The admin's own method once it is on, which they keep when the config changes, otherwise the one a new setup uses. */
const twoFactorShownMethod = computed(() => account.value?.two_factor.enabled_method ?? account.value?.two_factor.method ?? null);
/** The key in groups of four, easier to type into an app. */
const groupedSecret = computed(() => twoFactorSetup.value?.secret?.match(/.{1,4}/g)?.join(' ') ?? '');

/** The dialog's text for each action that asks for the current password. */
const dialogs = computed<Record<PasswordAction, { title: string; body: string; confirm: string; tone: 'danger' | 'neutral' }>>(() => ({
    'other-browsers': { title: t('account_confirm_password_heading'), body: t('account_other_browsers_help'), confirm: t('account_other_browsers_button'), tone: 'neutral' },
    delete: { title: t('account_delete_heading'), body: t('account_delete_body'), confirm: t('account_delete'), tone: 'danger' },
    'two-factor-on': { title: t('account_confirm_password_heading'), body: t('two_factor_turn_on_body'), confirm: t('two_factor_turn_on'), tone: 'neutral' },
    'two-factor-off': { title: t('two_factor_turn_off_heading'), body: t('two_factor_turn_off_body'), confirm: t('two_factor_turn_off'), tone: 'danger' },
    'recovery-codes': { title: t('account_confirm_password_heading'), body: t('two_factor_new_codes_body'), confirm: t('two_factor_new_codes'), tone: 'neutral' },
}));

const emailChanged = computed(() => account.value !== null && profile.email !== account.value.email);

onMounted(async () => {
    if (!isEnabled) {
        return;
    }

    try {
        applyAccount(await api.account());
    } catch (error) {
        loadError.value = (error as Error).message;
    }
});

function applyAccount(next: Account): void {
    account.value = next;
    profile.name = next.name;
    profile.email = next.email;
    profile.current_password = '';
    userName.value = next.name;
}

function firstError(errors: Errors, key: string): string | undefined {
    return errors[key]?.[0];
}

/**
 * Show a server message, or follow its redirect, such as the email verification page.
 */
function finish(result: AccountResult): boolean {
    if (result.redirect) {
        window.location.assign(result.redirect);

        return true;
    }

    if (result.message) {
        showNotice(result.message);
    }

    return false;
}

/**
 * Keep validation errors on their fields, and show anything else as a notice.
 */
function readErrors(error: unknown): Errors {
    if (error instanceof ApiError && error.status === 422) {
        return error.errors;
    }

    showNotice((error as Error).message, 'error');

    return {};
}

async function saveProfile(): Promise<void> {
    isSavingProfile.value = true;
    profileErrors.value = {};

    try {
        const result = await api.updateAccount({ ...profile });

        if (!finish(result) && result.data) {
            applyAccount(result.data);
        }
    } catch (error) {
        profileErrors.value = readErrors(error);
    } finally {
        isSavingProfile.value = false;
    }
}

async function savePassword(): Promise<void> {
    isSavingPassword.value = true;
    passwordErrors.value = {};

    try {
        finish(await api.updatePassword({ ...password }));
        Object.assign(password, { current_password: '', password: '', password_confirmation: '' });
    } catch (error) {
        passwordErrors.value = readErrors(error);
    } finally {
        isSavingPassword.value = false;
    }
}

async function askForPassword(action: PasswordAction): Promise<void> {
    pendingAction.value = action;
    confirmPassword.value = '';
    confirmError.value = null;

    await nextTick();
    document.getElementById('account-dialog-password')?.focus();
}

function closeConfirmation(): void {
    if (!isConfirming.value) {
        pendingAction.value = null;
    }
}

async function confirmAction(): Promise<void> {
    if (isConfirming.value || pendingAction.value === null) {
        return;
    }

    isConfirming.value = true;
    confirmError.value = null;

    try {
        const action = pendingAction.value;

        if (action === 'two-factor-on') {
            const started = await api.startTwoFactor(confirmPassword.value);
            pendingAction.value = null;
            twoFactorSetup.value = started.data;
            twoFactorCode.value = '';
            twoFactorError.value = null;

            if (started.message) {
                showNotice(started.message);
            }

            await nextTick();
            document.getElementById('account-two-factor-code')?.focus();
        } else if (action === 'two-factor-off' || action === 'recovery-codes') {
            const result = action === 'two-factor-off' ? await api.disableTwoFactor(confirmPassword.value) : await api.newRecoveryCodes(confirmPassword.value);
            pendingAction.value = null;
            applyTwoFactor(result);
        } else {
            const result = action === 'delete' ? await api.deleteAccount(confirmPassword.value) : await api.logoutOtherBrowsers(confirmPassword.value);
            pendingAction.value = null;
            finish(result);
        }
    } catch (error) {
        const errors = readErrors(error);
        confirmError.value = firstError(errors, 'current_password') ?? firstError(errors, 'two_factor') ?? null;
    } finally {
        isConfirming.value = false;
    }
}

function applyTwoFactor(result: TwoFactorResult): void {
    if (account.value) {
        account.value.two_factor = result.data;
    }

    recoveryCodes.value = result.recovery_codes ?? null;

    if (result.message) {
        showNotice(result.message);
    }
}

async function confirmTwoFactor(): Promise<void> {
    if (isConfirmingTwoFactor.value) {
        return;
    }

    isConfirmingTwoFactor.value = true;
    twoFactorError.value = null;

    try {
        applyTwoFactor(await api.confirmTwoFactor(twoFactorCode.value));
        twoFactorSetup.value = null;
    } catch (error) {
        twoFactorError.value = firstError(readErrors(error), 'code') ?? null;
    } finally {
        isConfirmingTwoFactor.value = false;
    }
}

async function resendTwoFactorCode(): Promise<void> {
    isResendingCode.value = true;

    try {
        showNotice((await api.resendTwoFactorCode()).message);
    } catch (error) {
        showNotice((error as Error).message, 'error');
    } finally {
        isResendingCode.value = false;
    }
}

async function copyRecoveryCodes(): Promise<void> {
    try {
        await navigator.clipboard.writeText((recoveryCodes.value ?? []).join('\n'));
        showNotice(t('two_factor_codes_copied'));
    } catch {
        showNotice(t('error_server'), 'error');
    }
}
</script>

<template>
    <NotFoundPage v-if="!isEnabled" />
    <div v-else class="max-w-2xl">
        <h1 class="text-2xl font-semibold tracking-tight">{{ t('account') }}</h1>

        <p v-if="loadError" role="alert" class="mt-4 text-sm text-danger">{{ loadError }}</p>
        <p v-else-if="!account" class="mt-4 text-sm text-muted">{{ t('account_loading') }}</p>

        <template v-else>
            <form class="mt-5 rounded-lg bg-surface shadow-card" novalidate data-account-profile @submit.prevent="saveProfile">
                <div class="flex flex-col gap-5 p-6">
                    <div>
                        <h2 class="text-base font-semibold">{{ t('account_profile') }}</h2>
                        <p class="mt-1 text-sm text-muted">{{ t('account_profile_help') }}</p>
                    </div>

                    <div>
                        <label for="account-name" class="flex items-center gap-1.5 text-sm font-medium">
                            {{ t('account_name') }}
                            <span class="text-danger" aria-hidden="true">*</span>
                            <span class="sr-only">{{ t('required') }}</span>
                        </label>
                        <input
                            id="account-name"
                            v-model="profile.name"
                            type="text"
                            autocomplete="name"
                            required
                            maxlength="255"
                            class="mt-1.5"
                            :class="inputClasses"
                            :aria-invalid="firstError(profileErrors, 'name') ? true : undefined"
                            :aria-describedby="firstError(profileErrors, 'name') ? 'account-name-error' : undefined"
                        />
                        <p v-if="firstError(profileErrors, 'name')" id="account-name-error" class="mt-1 text-sm text-danger">{{ firstError(profileErrors, 'name') }}</p>
                    </div>

                    <div>
                        <label for="account-email" class="flex items-center gap-1.5 text-sm font-medium">
                            {{ t('account_email') }}
                            <span class="text-danger" aria-hidden="true">*</span>
                            <span class="sr-only">{{ t('required') }}</span>
                        </label>
                        <input
                            id="account-email"
                            v-model="profile.email"
                            type="email"
                            autocomplete="username"
                            required
                            maxlength="255"
                            class="mt-1.5"
                            :class="inputClasses"
                            :aria-invalid="firstError(profileErrors, 'email') ? true : undefined"
                            :aria-describedby="firstError(profileErrors, 'email') ? 'account-email-error' : emailChanged && account.email_verification ? 'account-email-help' : undefined"
                        />
                        <p v-if="firstError(profileErrors, 'email')" id="account-email-error" class="mt-1 text-sm text-danger">{{ firstError(profileErrors, 'email') }}</p>
                        <p v-else-if="emailChanged && account.email_verification" id="account-email-help" class="mt-1 text-sm text-muted">{{ t('account_email_reverify') }}</p>
                    </div>

                    <div v-if="emailChanged">
                        <label for="account-email-password" class="flex items-center gap-1.5 text-sm font-medium">
                            {{ t('account_current_password') }}
                            <span class="text-danger" aria-hidden="true">*</span>
                            <span class="sr-only">{{ t('required') }}</span>
                        </label>
                        <div class="mt-1.5">
                            <AppPasswordInput
                                v-model="profile.current_password"
                                input-id="account-email-password"
                                autocomplete="current-password"
                                required
                                :invalid="Boolean(firstError(profileErrors, 'current_password'))"
                                :described-by="firstError(profileErrors, 'current_password') ? 'account-email-password-error' : 'account-email-password-help'"
                            />
                        </div>
                        <p v-if="firstError(profileErrors, 'current_password')" id="account-email-password-error" class="mt-1 text-sm text-danger">
                            {{ firstError(profileErrors, 'current_password') }}
                        </p>
                        <p v-else id="account-email-password-help" class="mt-1 text-sm text-muted">{{ t('account_current_password_for_email') }}</p>
                    </div>
                </div>

                <div class="flex rounded-b-lg border-t border-line bg-raised px-4 py-3 sm:px-6">
                    <AppButton variant="primary" type="submit" :disabled="isSavingProfile" :aria-busy="isSavingProfile">
                        <component :is="icon(isSavingProfile ? 'loader' : 'save')" class="size-4" :class="{ 'motion-safe:animate-spin': isSavingProfile }" aria-hidden="true" />
                        {{ t('account_save_profile') }}
                    </AppButton>
                </div>
            </form>

            <form class="mt-6 rounded-lg bg-surface shadow-card" novalidate data-account-password @submit.prevent="savePassword">
                <!-- Password managers pair a new password with the account it belongs to through this field. -->
                <input type="text" class="hidden" autocomplete="username" :value="account.email" readonly tabindex="-1" aria-hidden="true" />

                <div class="flex flex-col gap-5 p-6">
                    <div>
                        <h2 class="text-base font-semibold">{{ t('account_password') }}</h2>
                        <p class="mt-1 text-sm text-muted">{{ t('account_password_help') }}</p>
                    </div>

                    <div v-for="input in [
                        { key: 'current_password', id: 'account-current-password', label: t('account_current_password'), autocomplete: 'current-password', generator: null },
                        { key: 'password', id: 'account-new-password', label: t('account_new_password'), autocomplete: 'new-password', generator: 20 },
                        { key: 'password_confirmation', id: 'account-confirm-password', label: t('account_confirm_password'), autocomplete: 'new-password', generator: null },
                    ] as const" :key="input.key">
                        <label :for="input.id" class="flex items-center gap-1.5 text-sm font-medium">
                            {{ input.label }}
                            <span class="text-danger" aria-hidden="true">*</span>
                            <span class="sr-only">{{ t('required') }}</span>
                        </label>
                        <div class="mt-1.5">
                            <AppPasswordInput
                                v-model="password[input.key]"
                                :input-id="input.id"
                                :autocomplete="input.autocomplete"
                                :generator-length="input.generator"
                                required
                                :invalid="Boolean(firstError(passwordErrors, input.key))"
                                :described-by="firstError(passwordErrors, input.key) ? `${input.id}-error` : undefined"
                            />
                        </div>
                        <p v-if="firstError(passwordErrors, input.key)" :id="`${input.id}-error`" class="mt-1 text-sm text-danger">{{ firstError(passwordErrors, input.key) }}</p>
                    </div>
                </div>

                <div class="flex rounded-b-lg border-t border-line bg-raised px-4 py-3 sm:px-6">
                    <AppButton variant="primary" type="submit" :disabled="isSavingPassword" :aria-busy="isSavingPassword">
                        <component :is="icon(isSavingPassword ? 'loader' : 'shield')" class="size-4" :class="{ 'motion-safe:animate-spin': isSavingPassword }" aria-hidden="true" />
                        {{ t('account_save_password') }}
                    </AppButton>
                </div>
            </form>

            <section v-if="account.two_factor.available" class="mt-6 rounded-lg bg-surface p-6 shadow-card" data-account-two-factor>
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold">{{ t('two_factor') }}</h2>
                        <p class="mt-1 text-sm text-muted">{{ t(twoFactorShownMethod === 'email' ? 'two_factor_help_email' : 'two_factor_help_authenticator') }}</p>
                    </div>
                    <span
                        class="flex-none rounded px-2 py-0.5 text-xs font-medium"
                        :class="account.two_factor.enabled ? 'bg-accent-soft text-accent' : 'bg-raised text-muted'"
                    >
                        {{ account.two_factor.enabled ? t('two_factor_on') : t('two_factor_off') }}
                    </span>
                </div>

                <div v-if="recoveryCodes" class="mt-5 rounded-md border border-line bg-raised p-4" data-recovery-codes>
                    <h3 class="text-sm font-semibold">{{ t('two_factor_recovery_heading') }}</h3>
                    <p class="mt-1 text-sm text-muted">{{ t('two_factor_recovery_help') }}</p>
                    <ul class="mt-3 grid grid-cols-2 gap-x-6 gap-y-1 font-mono text-sm sm:max-w-sm">
                        <li v-for="code in recoveryCodes" :key="code">{{ code }}</li>
                    </ul>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <AppButton @click="copyRecoveryCodes">
                            <Copy class="size-4" aria-hidden="true" />
                            {{ t('two_factor_copy_codes') }}
                        </AppButton>
                        <AppButton variant="primary" @click="recoveryCodes = null">{{ t('two_factor_codes_saved') }}</AppButton>
                    </div>
                </div>

                <form v-else-if="twoFactorSetup" class="mt-5 flex flex-col gap-4" novalidate data-two-factor-setup @submit.prevent="confirmTwoFactor">
                    <template v-if="twoFactorSetup.method === 'authenticator'">
                        <p class="text-sm">{{ t('two_factor_scan') }}</p>
                        <!-- The QR code keeps a white background in both themes, so phones can read it. -->
                        <div class="w-fit rounded-md border border-line bg-white p-2" role="img" :aria-label="t('two_factor_qr_label')" v-html="twoFactorSetup.qr_svg" />
                        <div class="text-sm">
                            <p class="text-muted">{{ t('two_factor_manual_key') }}</p>
                            <code class="mt-1 inline-block rounded bg-raised px-2 py-1 font-mono tracking-wider break-all select-all">{{ groupedSecret }}</code>
                        </div>
                    </template>
                    <p v-else class="text-sm">{{ t('two_factor_enter_email_code', { email: twoFactorSetup.email ?? account.email }) }}</p>

                    <div>
                        <label for="account-two-factor-code" class="text-sm font-medium">{{ t('two_factor_code') }}</label>
                        <input
                            id="account-two-factor-code"
                            v-model="twoFactorCode"
                            type="text"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            maxlength="10"
                            class="mt-1.5 max-w-40 font-mono tracking-widest"
                            :class="inputClasses"
                            :aria-invalid="twoFactorError ? true : undefined"
                            :aria-describedby="twoFactorError ? 'account-two-factor-code-error' : undefined"
                        />
                        <p v-if="twoFactorError" id="account-two-factor-code-error" role="alert" class="mt-1 text-sm text-danger">{{ twoFactorError }}</p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <AppButton variant="primary" type="submit" :disabled="isConfirmingTwoFactor || twoFactorCode.trim() === ''" :aria-busy="isConfirmingTwoFactor">
                            <ShieldCheck class="size-4" aria-hidden="true" />
                            {{ t('two_factor_confirm') }}
                        </AppButton>
                        <AppButton v-if="twoFactorSetup.method === 'email'" :disabled="isResendingCode" @click="resendTwoFactorCode">{{ t('two_factor_resend') }}</AppButton>
                        <AppButton @click="twoFactorSetup = null">{{ t('cancel') }}</AppButton>
                    </div>
                </form>

                <div v-else-if="account.two_factor.enabled" class="mt-4">
                    <p class="text-sm">{{ t(account.two_factor.enabled_method === 'email' ? 'two_factor_status_email' : 'two_factor_status_authenticator') }}</p>
                    <p class="mt-1 text-sm text-muted">{{ t('two_factor_codes_left', { count: account.two_factor.recovery_codes_left }) }}</p>
                    <p v-if="account.two_factor.method && account.two_factor.enabled_method !== account.two_factor.method" class="mt-3 rounded-md bg-raised px-3 py-2 text-sm" data-two-factor-method-changed>
                        {{ t(account.two_factor.method === 'email' ? 'two_factor_switch_to_email' : 'two_factor_switch_to_authenticator') }}
                    </p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <AppButton @click="askForPassword('recovery-codes')">
                            <KeyRound class="size-4" aria-hidden="true" />
                            {{ t('two_factor_new_codes') }}
                        </AppButton>
                        <AppButton variant="danger" @click="askForPassword('two-factor-off')">
                            <ShieldOff class="size-4" aria-hidden="true" />
                            {{ t('two_factor_turn_off') }}
                        </AppButton>
                    </div>
                </div>

                <AppButton v-else class="mt-4" @click="askForPassword('two-factor-on')">
                    <ShieldCheck class="size-4" aria-hidden="true" />
                    {{ t('two_factor_turn_on') }}
                </AppButton>
            </section>

            <section class="mt-6 rounded-lg bg-surface p-6 shadow-card" data-account-other-browsers>
                <h2 class="text-base font-semibold">{{ t('account_other_browsers') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ t('account_other_browsers_help') }}</p>
                <AppButton class="mt-4" @click="askForPassword('other-browsers')">
                    <component :is="icon('log-out')" class="size-4" aria-hidden="true" />
                    {{ t('account_other_browsers_button') }}
                </AppButton>
            </section>

            <section v-if="account.can_delete" class="mt-6 rounded-lg bg-surface p-6 shadow-card" data-account-delete>
                <h2 class="text-base font-semibold text-danger">{{ t('account_delete') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ t('account_delete_help') }}</p>
                <AppButton variant="danger" class="mt-4" @click="askForPassword('delete')">
                    <component :is="icon('trash')" class="size-4" aria-hidden="true" />
                    {{ t('account_delete') }}
                </AppButton>
            </section>
        </template>

        <ConfirmDialog
            :open="pendingAction !== null"
            :title="pendingAction ? dialogs[pendingAction].title : ''"
            :confirm-label="pendingAction ? dialogs[pendingAction].confirm : ''"
            :tone="pendingAction ? dialogs[pendingAction].tone : 'neutral'"
            :busy="isConfirming"
            @confirm="confirmAction"
            @cancel="closeConfirmation"
        >
            <p>{{ pendingAction ? dialogs[pendingAction].body : '' }}</p>
            <form class="mt-4 text-ink" novalidate @submit.prevent="confirmAction">
                <label for="account-dialog-password" class="text-sm font-medium">{{ t('account_current_password') }}</label>
                <div class="mt-1.5">
                    <AppPasswordInput
                        v-model="confirmPassword"
                        input-id="account-dialog-password"
                        autocomplete="current-password"
                        required
                        :invalid="confirmError !== null"
                        :described-by="confirmError ? 'account-dialog-password-error' : undefined"
                    />
                </div>
                <p v-if="confirmError" id="account-dialog-password-error" role="alert" class="mt-1 text-sm text-danger">{{ confirmError }}</p>
            </form>
        </ConfirmDialog>
    </div>
</template>
