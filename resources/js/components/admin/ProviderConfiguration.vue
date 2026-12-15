<script setup lang="ts">
import { Pencil, PlugZap, Plus, TriangleAlert } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import ActiveSwitch from '@/components/admin/ActiveSwitch.vue';
import ModelPanel from '@/components/admin/ModelPanel.vue';
import ProviderPanel from '@/components/admin/ProviderPanel.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import UnsavedChangesDialog from '@/components/UnsavedChangesDialog.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useAdminProviderActions } from '@/composables/actions/adminProviders';
import { useEditPanel } from '@/composables/useEditPanel';
import { notSetUp, seconds, shortId } from '@/lib/adminOps';
import { detailDate } from '@/lib/contentHistory';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import type { AdminProvidersPageProps, AiModel, AvailableModel } from '@/types';

/**
 * AI Providers → Configuration (HLD A7, C4): providers, models (every active one
 * can be chosen by users, D-070), Test Connection and recent attempts (metadata only).
 */
const props = defineProps<
    Pick<
        AdminProvidersPageProps,
        | 'providers'
        | 'models'
        | 'availableModels'
        | 'health'
        | 'attempts'
        | 'limits'
    > & { local: boolean }
>();

type Provider = AdminProvidersPageProps['providers'][number];

const actions = useAdminProviderActions();
const providers = ref<Provider[]>(props.providers);
const models = ref<AiModel[]>(props.models);
watch(
    () => props.providers,
    (value) => (providers.value = value),
);
watch(
    () => props.models,
    (value) => (models.value = value),
);

const providerPanel = useEditPanel<Provider>();
const modelPanel = useEditPanel<AiModel>();
const panelOpen = computed(
    () => providerPanel.target.value || modelPanel.target.value,
);

// One panel at a time.
async function editProvider(row: Provider | null): Promise<void> {
    await modelPanel.close();

    if (!modelPanel.target.value) {
        await providerPanel.open(row);
    }
}
async function editModel(row: AiModel): Promise<void> {
    await providerPanel.close();

    if (!providerPanel.target.value) {
        await modelPanel.open(row);
    }
}

// A model from config/ai.php gets its row when its limits are saved.
const settingUp = ref<AvailableModel | null>(null);
const available = computed(() => notSetUp(props.availableModels, models.value));

async function setUpModel(model: AvailableModel): Promise<void> {
    await providerPanel.close();

    if (providerPanel.target.value) {
        return;
    }

    const before = modelPanel.target.value;
    await modelPanel.open(null);

    // Unchanged when the admin chose to keep editing the open one.
    if (modelPanel.target.value !== before) {
        settingUp.value = model;
    }
}

function upsert<T extends { id: number }>(list: T[], row: T): T[] {
    return list.some((item) => item.id === row.id)
        ? list.map((item) => (item.id === row.id ? row : item))
        : [...list, row];
}

function savedProvider(row: Provider): void {
    providers.value = upsert(providers.value, row);
    providerPanel.finish();
}
function savedModel(row: AiModel): void {
    models.value = upsert(models.value, row);
    modelPanel.finish();
}

function report(result: { ok: boolean; message: string }): boolean {
    if (result.ok) {
        toast.success(result.message);
    } else {
        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
    }

    return result.ok;
}

async function enable(
    kind: 'provider' | 'model',
    id: number,
    enabled: boolean,
): Promise<void> {
    if (!report(await actions.setEnabled(kind, id, enabled))) {
        return;
    }

    const change = <T extends { id: number }>(item: T) =>
        item.id === id ? { ...item, is_enabled: enabled } : item;

    if (kind === 'provider') {
        providers.value = providers.value.map(change);
    } else {
        models.value = models.value.map(change);
    }
}

const testing = ref<number | null>(null);

async function test(provider: Provider): Promise<void> {
    testing.value = provider.id;
    const result = await actions.testConnection(provider.id);
    testing.value = null;
    report(result);
    providers.value = providers.value.map((item) =>
        item.id === provider.id
            ? {
                  ...item,
                  last_test: {
                      ok: result.ok,
                      latency_ms: result.latency_ms ?? null,
                      at: new Date().toISOString(),
                  },
              }
            : item,
    );
}

const warning = computed(() =>
    models.value.some(
        (model) =>
            model.is_enabled &&
            providers.value.find((p) => p.id === model.provider_id)?.is_enabled,
    )
        ? null
        : 'No model is active, or its provider is disabled, so users cannot generate.',
);

const status = (model: AiModel) =>
    !model.is_enabled
        ? 'disabled'
        : (props.health.find((h) => h.model_id === model.id)?.status ?? null);

const when = (iso: string) => detailDate(iso, props.local);
const number = (value: number | null) =>
    value === null ? '—' : value.toLocaleString('en-US');

const outcomes = {
    completed: 'Completed',
    incomplete: 'Incomplete',
    failed: 'Failed',
    test_ok: 'Test OK',
};

const heading =
    'px-3 py-2.5 text-[11px] font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase';
const cell = 'px-3 py-2.5';
</script>

<template>
    <p
        v-if="warning"
        role="alert"
        class="flex gap-2 rounded-lg bg-warning-soft p-3 text-[13px] text-warning"
    >
        <TriangleAlert class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
        {{ warning }}
    </p>

    <div
        class="grid grid-cols-1 items-start gap-4"
        :class="panelOpen && 'xl:grid-cols-[minmax(0,1fr)_22rem]'"
    >
        <div class="flex min-w-0 flex-col gap-4">
            <section
                aria-label="Providers"
                class="min-w-0 overflow-hidden rounded-lg border border-border bg-card shadow-xs"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b border-border p-4"
                >
                    <h2 class="text-[15px] font-semibold">Providers</h2>
                    <Button variant="outline" @click="editProvider(null)">
                        <Plus class="size-4" />Add provider
                    </Button>
                </div>
                <div class="relative overflow-x-auto">
                    <table class="w-full min-w-2xl text-left text-[13px]">
                        <thead class="bg-muted/60">
                            <tr>
                                <th :class="heading">Provider</th>
                                <th :class="heading">API key</th>
                                <th :class="heading">Enabled</th>
                                <th :class="[heading, 'text-right']">
                                    Priority
                                </th>
                                <th :class="heading">Last test</th>
                                <th :class="heading">
                                    <span class="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="row in providers" :key="row.id">
                                <td :class="cell">
                                    <span class="font-medium">{{
                                        row.label
                                    }}</span>
                                    <span
                                        class="block font-mono text-xs text-muted-foreground"
                                        >{{ row.driver }}</span
                                    >
                                </td>
                                <td :class="[cell, 'font-mono text-xs']">
                                    {{ row.api_key_hint ?? 'No key' }}
                                </td>
                                <td :class="cell">
                                    <ActiveSwitch
                                        :model-value="row.is_enabled"
                                        :label="`${row.label} enabled`"
                                        @update:model-value="
                                            (value) =>
                                                enable(
                                                    'provider',
                                                    row.id,
                                                    value,
                                                )
                                        "
                                    />
                                </td>
                                <td :class="[cell, 'text-right tabular-nums']">
                                    {{ row.priority }}
                                </td>
                                <td :class="cell">
                                    <template v-if="row.last_test">
                                        <span
                                            :class="
                                                row.last_test.ok
                                                    ? 'text-success'
                                                    : 'text-danger'
                                            "
                                            >{{
                                                row.last_test.ok
                                                    ? 'OK'
                                                    : 'Failed'
                                            }}</span
                                        >
                                        · {{ when(row.last_test.at) }}
                                    </template>
                                    <template v-else>Never</template>
                                </td>
                                <td :class="[cell, 'text-right']">
                                    <div class="flex justify-end gap-1">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            :disabled="testing !== null"
                                            @click="test(row)"
                                        >
                                            <Spinner
                                                v-if="testing === row.id"
                                                class="size-3.5"
                                            />
                                            <PlugZap v-else class="size-3.5" />
                                            Test Connection
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            class="size-8"
                                            :aria-label="`Edit ${row.label}`"
                                            @click="editProvider(row)"
                                        >
                                            <Pencil class="size-4" />
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section
                aria-label="Models"
                class="min-w-0 overflow-hidden rounded-lg border border-border bg-card shadow-xs"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b border-border p-4"
                >
                    <div>
                        <h2 class="text-[15px] font-semibold">Models</h2>
                        <p class="text-xs text-muted-foreground">
                            Users can choose every active model. Models come
                            from config/ai.php; set one up to add it.
                        </p>
                    </div>
                </div>
                <div class="relative overflow-x-auto">
                    <table class="w-full min-w-4xl text-left text-[13px]">
                        <thead class="bg-muted/60">
                            <tr>
                                <th :class="heading">Model id</th>
                                <th :class="heading">Active</th>
                                <th :class="[heading, 'text-right']">
                                    Max conc.
                                </th>
                                <th :class="[heading, 'text-right']">RPM</th>
                                <th :class="[heading, 'text-right']">TPM</th>
                                <th :class="[heading, 'text-right']">RPD</th>
                                <th :class="[heading, 'text-right']">
                                    First token
                                </th>
                                <th :class="heading">Languages</th>
                                <th :class="[heading, 'text-right']">
                                    Max output
                                </th>
                                <th :class="heading">Status</th>
                                <th :class="heading">
                                    <span class="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="row in models" :key="row.id">
                                <td
                                    :class="[
                                        cell,
                                        'font-mono text-xs whitespace-nowrap',
                                    ]"
                                >
                                    {{ row.model_id }}
                                </td>
                                <td :class="cell">
                                    <ActiveSwitch
                                        :model-value="row.is_enabled"
                                        :label="`${row.model_id} active`"
                                        @update:model-value="
                                            (value) =>
                                                enable('model', row.id, value)
                                        "
                                    />
                                </td>
                                <td :class="[cell, 'text-right tabular-nums']">
                                    {{ row.max_concurrency }}
                                </td>
                                <td :class="[cell, 'text-right tabular-nums']">
                                    {{ number(row.rpm_limit) }}
                                </td>
                                <td :class="[cell, 'text-right tabular-nums']">
                                    {{ number(row.tpm_limit) }}
                                </td>
                                <td :class="[cell, 'text-right tabular-nums']">
                                    {{ number(row.rpd_limit) }}
                                </td>
                                <td :class="[cell, 'text-right tabular-nums']">
                                    {{ row.first_token_timeout_s }} s
                                </td>
                                <td :class="cell">
                                    {{ row.languages.join(', ') }}
                                </td>
                                <td :class="[cell, 'text-right tabular-nums']">
                                    {{ number(row.max_output_tokens) }}
                                </td>
                                <td :class="cell">
                                    <StatusBadge
                                        v-if="status(row)"
                                        domain="health"
                                        :status="status(row)!"
                                    />
                                    <template v-else>—</template>
                                </td>
                                <td :class="[cell, 'text-right']">
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="size-8"
                                        :aria-label="`Edit ${row.model_id}`"
                                        @click="editModel(row)"
                                    >
                                        <Pencil class="size-4" />
                                    </Button>
                                </td>
                            </tr>
                            <tr
                                v-for="row in available"
                                :key="row.model_id"
                                class="text-muted-foreground"
                            >
                                <td
                                    :class="[
                                        cell,
                                        'font-mono text-xs whitespace-nowrap',
                                    ]"
                                >
                                    {{ row.model_id }}
                                </td>
                                <td :class="cell" colspan="7">Not set up</td>
                                <td :class="[cell, 'text-right tabular-nums']">
                                    {{ number(row.max_output_tokens) }}
                                </td>
                                <td :class="cell">—</td>
                                <td :class="[cell, 'text-right']">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        :aria-label="`Set up ${row.model_id}`"
                                        @click="setUpModel(row)"
                                    >
                                        Set up
                                    </Button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section
                aria-label="Recent attempts"
                class="min-w-0 overflow-hidden rounded-lg border border-border bg-card shadow-xs"
            >
                <div class="border-b border-border p-4">
                    <h2 class="text-[15px] font-semibold">Recent attempts</h2>
                    <p class="text-xs text-muted-foreground">
                        Metadata only. Tests are excluded from user metrics.
                    </p>
                </div>
                <p
                    v-if="attempts.length === 0"
                    class="p-6 text-center text-[13px] text-muted-foreground"
                >
                    No recent attempts.
                </p>
                <div v-else class="relative overflow-x-auto">
                    <table class="w-full min-w-3xl text-left text-[13px]">
                        <thead class="bg-muted/60">
                            <tr>
                                <th :class="heading">Time</th>
                                <th :class="heading">Generation</th>
                                <th :class="heading">Outcome</th>
                                <th :class="[heading, 'text-right']">
                                    First token
                                </th>
                                <th :class="[heading, 'text-right']">Total</th>
                                <th :class="[heading, 'text-right']">
                                    Tokens in / out
                                </th>
                                <th :class="heading">Error class</th>
                                <th :class="[heading, 'text-right']">HTTP</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="row in attempts" :key="row.id">
                                <td :class="[cell, 'whitespace-nowrap']">
                                    {{ when(row.occurred_at) }}
                                </td>
                                <td :class="[cell, 'font-mono text-xs']">
                                    {{
                                        row.generation_id
                                            ? shortId(row.generation_id)
                                            : 'Test'
                                    }}
                                </td>
                                <td :class="cell">
                                    {{ outcomes[row.outcome] }}
                                </td>
                                <td :class="[cell, 'text-right tabular-nums']">
                                    {{ seconds(row.first_token_ms) }}
                                </td>
                                <td :class="[cell, 'text-right tabular-nums']">
                                    {{ seconds(row.total_ms) }}
                                </td>
                                <td :class="[cell, 'text-right tabular-nums']">
                                    {{ number(row.input_tokens) }} /
                                    {{ number(row.output_tokens) }}
                                </td>
                                <td :class="[cell, 'font-mono text-xs']">
                                    {{ row.error_class ?? '—' }}
                                </td>
                                <td :class="[cell, 'text-right tabular-nums']">
                                    {{ row.http_status ?? '—' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <ProviderPanel
            v-if="providerPanel.target.value"
            :key="`p${providerPanel.target.value.row?.id ?? 'new'}`"
            :editing="providerPanel.target.value.row"
            @close="providerPanel.close"
            @saved="savedProvider"
            @dirty="(value) => (providerPanel.dirty.value = value)"
        />
        <ModelPanel
            v-if="modelPanel.target.value"
            :key="`m${modelPanel.target.value.row?.id ?? settingUp?.model_id}`"
            :editing="modelPanel.target.value.row"
            :setting-up="settingUp"
            :models="models"
            :limits="limits"
            @close="modelPanel.close"
            @saved="savedModel"
            @dirty="(value) => (modelPanel.dirty.value = value)"
        />
    </div>

    <UnsavedChangesDialog :unsaved="providerPanel.unsaved" />
    <UnsavedChangesDialog :unsaved="modelPanel.unsaved" />
</template>
