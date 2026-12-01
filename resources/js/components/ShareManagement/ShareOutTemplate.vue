<template>
    <div class="card">
        <div class="card-header d-flex align-items-center gap-2">
            <h4 class="mb-0 me-auto">Share out template</h4>
            <a :href="`/groups/${groupId}/share-outs`" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Share outs</a>
        </div>
        <div class="card-body">
            <p class="text-muted small">
                These choices fill in the form for each new share out and can be changed for that cycle. Share outs already calculated keep their own settings.
            </p>
            <ShareOutSettingsForm :model-value="settings" :errors="errors" :funds="funds" :income-types="incomeTypes" template-only />
        </div>
        <div class="card-footer text-end">
            <button @click="save" class="btn btn-primary" :disabled="saving">Save template</button>
        </div>
    </div>
</template>

<script>
import ShareOutSettingsForm from "./ShareOutSettingsForm.vue";

export default {
    props: {
        groupId: { type: Number, required: true },
        template: { type: Object, default: null },
        funds: { type: Array, default: () => [] },
        incomeTypes: { type: Array, default: () => [] },
    },

    data() {
        return {
            settings: ShareOutSettingsForm.fromSettings(this.template),
            errors: {},
            saving: false,
        };
    },

    methods: {
        save() {
            this.saving = true;
            this.errors = {};

            axios
                .put(`/groups/${this.groupId}/share-out-template`, { settings: this.settings })
                .then((response) => this.$toast.success(response.data.message))
                .catch((error) => {
                    this.errors = error.response?.data?.errors ?? {};
                    this.$toast.error(error.response?.data?.message ?? "Something went wrong. Please try again.");
                })
                .finally(() => (this.saving = false));
        },
    },
};
</script>
