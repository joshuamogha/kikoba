<template>
    <div class="card">
        <div class="card-header">
            <PaymentToolbar title="Financial cycles" :groups="groups" :group-id="groupId" :statuses="['draft', 'open', 'closed']"
                :can-manage="canManage" add-label="Cycle" @group="onGroup" @search="onSearch" @status="onStatus"
                @add="openForm({ id: null, name: '', contribution_frequency_id: '', start_date: '', end_date: '' })" />
        </div>
        <div class="card-body p-0">
            <table class="table table-striped mb-0 align-middle">
                <thead>
                    <tr><th>#</th><th>Name</th><th>Frequency</th><th>Start</th><th>End</th><th>Status</th><th v-if="canManage">Action</th></tr>
                </thead>
                <tbody>
                    <tr v-for="item in items" :key="item.id">
                        <td>{{ item.cycle_number }}</td>
                        <td>{{ item.name }}</td>
                        <td>{{ item.frequency }}</td>
                        <td>{{ item.start_date }}</td>
                        <td>{{ item.end_date }}</td>
                        <td><StatusBadge :status="item.status" /></td>
                        <td v-if="canManage">
                            <div class="btn-group">
                                <button v-if="item.status === 'draft'" @click="change(item, 'open')" class="btn btn-success" title="Open"><i class="bi bi-play-circle"></i></button>
                                <button v-if="item.status === 'closed'" @click="change(item, 'open')" class="btn btn-success" title="Reopen"><i class="bi bi-unlock"></i></button>
                                <button v-if="item.status === 'open'" @click="change(item, 'close')" class="btn btn-warning" title="Close"><i class="bi bi-lock"></i></button>
                                <button v-if="item.status !== 'closed'" @click="openForm({ ...item })" class="btn btn-secondary" title="Edit"><i class="bi bi-pencil"></i></button>
                                <button @click="openMove(item)" class="btn btn-info" title="Move contributions"><i class="bi bi-arrow-left-right"></i></button>
                                <button @click="deleting = item" class="btn btn-danger" title="Delete"><i class="bi bi-trash"></i></button>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!items.length"><td :colspan="canManage ? 7 : 6" class="text-center text-muted py-4">{{ emptyMessage }}</td></tr>
                </tbody>
            </table>
        </div>
        <div v-if="meta.total" class="card-footer"><Pagination :meta="meta" @change="load" /></div>

        <ConfirmModal v-if="deleting" @close="deleting = null">
            <template v-slot:header><h4>Alert</h4></template>
            <template v-slot:body>Delete "{{ deleting.name }}"? Only a cycle with no contributions, shares, loans or other records can be deleted. Otherwise close it.</template>
            <template v-slot:footer><button @click="destroy" class="btn btn-danger">Delete</button></template>
        </ConfirmModal>

        <LargeModal v-if="moving" @close="moving = null">
            <template v-slot:header><h4>Move contributions from {{ moving.name }}</h4></template>
            <template v-slot:body>
                <p class="text-muted small">The chosen contributions, with the shares they bought, move to another cycle. Amounts, months, dates and cash records stay the same. A cycle with an approved or posted share out must have it withdrawn or reversed first.</p>
                <div class="row">
                    <div class="col-md-6"><BaseSelect v-model="move.target_cycle_id" label="Move to" :options="moveTargets" :error="errors.target_cycle_id?.[0]" /></div>
                    <div class="col-md-6"><DatePicker v-model="move.paid_from" label="Paid on or after (optional)" :error="errors.paid_from?.[0]" /></div>
                </div>
                <div v-if="moveError" class="alert alert-danger py-2 mb-0">{{ moveError }}</div>
                <div v-else-if="movable && !movable.length" class="text-muted text-center py-3">There are no contributions to move.</div>
                <table v-else-if="movable" class="table table-sm table-striped mb-0 align-middle">
                    <thead>
                        <tr><th style="width: 1%"><input type="checkbox" class="form-check-input" :checked="selected.length === movable.length" @change="toggleAll" title="Select all" /></th><th>Number</th><th>Member</th><th>Month</th><th>Date paid</th><th class="text-end">Total</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in movable" :key="row.id">
                            <td><input type="checkbox" class="form-check-input" :value="row.id" v-model="selected" /></td>
                            <td>{{ row.contribution_number }}</td>
                            <td>{{ row.member }}</td>
                            <td>{{ row.period }}</td>
                            <td>{{ row.contribution_date }}</td>
                            <td class="text-end">{{ money(row.total_amount) }}</td>
                            <td><StatusBadge :status="row.status" /></td>
                        </tr>
                    </tbody>
                </table>
            </template>
            <template v-slot:footer>
                <button @click="moveContributions" class="btn btn-primary" :disabled="saving || !selected.length">Move {{ selected.length }} contribution(s)</button>
            </template>
        </LargeModal>

        <LargeModal v-if="formModal" @close="closeModal">
            <template v-slot:header><h4>{{ form.id ? "Edit cycle" : "Add cycle" }}</h4></template>
            <template v-slot:body>
                <div class="row">
                    <div class="col-md-6"><BaseInput v-model="form.name" label="Name" :error="errors.name?.[0]" /></div>
                    <div class="col-md-6"><BaseSelect v-model="form.contribution_frequency_id" label="Contribution frequency" :options="options.frequencies" :error="errors.contribution_frequency_id?.[0]" /></div>
                    <div class="col-md-6"><DatePicker v-model="form.start_date" label="Start date" :error="errors.start_date?.[0]" /></div>
                    <div class="col-md-6"><DatePicker v-model="form.end_date" label="End date" :error="errors.end_date?.[0]" /></div>
                </div>
            </template>
            <template v-slot:footer>
                <button @click="save" class="btn btn-primary" :disabled="saving">{{ form.id ? "Update" : "Save" }}</button>
            </template>
        </LargeModal>
    </div>
</template>

<script>
import paymentPage from "../../utils/paymentPage";

export default {
    mixins: [paymentPage],

    data() {
        return { endpoint: "/financial-cycles", deleting: null, moving: null, move: {}, movable: null, selected: [], moveError: "" };
    },

    computed: {
        moveTargets() {
            return (this.options.move_targets ?? []).filter((target) => target.value !== this.moving?.id);
        },
    },

    watch: {
        "move.target_cycle_id": "preview",
        "move.paid_from": "preview",
    },

    methods: {
        openMove(item) {
            this.moving = item;
            this.move = { target_cycle_id: "", paid_from: "" };
            this.errors = {};
            this.resetPreview();
        },

        resetPreview() {
            this.movable = null;
            this.selected = [];
            this.moveError = "";
        },

        preview() {
            this.resetPreview();

            const cycle = this.moving;
            const { target_cycle_id, paid_from } = this.move;

            if (!cycle || !target_cycle_id) {
                return;
            }

            // Only the answer to the latest choice is shown.
            const isStale = () => this.moving !== cycle || this.move.target_cycle_id !== target_cycle_id || this.move.paid_from !== paid_from;

            axios
                .get(`${this.endpoint}/${cycle.id}/move-contributions`, { params: { group_id: this.groupId, target_cycle_id, paid_from } })
                .then((response) => {
                    if (isStale()) {
                        return;
                    }

                    this.movable = response.data.data;
                    this.selected = this.movable.map((row) => row.id);
                })
                .catch((error) => {
                    if (isStale()) {
                        return;
                    }

                    if (error.response?.data?.error) {
                        this.moveError = error.response.data.error;
                        return;
                    }

                    this.handleError(error);
                });
        },

        toggleAll(event) {
            this.selected = event.target.checked ? this.movable.map((row) => row.id) : [];
        },

        moveContributions() {
            this.saving = true;

            axios
                .post(`${this.endpoint}/${this.moving.id}/move-contributions`, { group_id: this.groupId, target_cycle_id: this.move.target_cycle_id, contribution_ids: this.selected })
                .then((response) => {
                    this.moving = null;
                    this.$toast.success(response.data.message);
                    this.load(this.meta.current_page);
                })
                .catch(this.handleError)
                .finally(() => (this.saving = false));
        },

        change(item, action) {
            this.act(axios.patch(`${this.endpoint}/${item.id}/${action}`));
        },

        destroy() {
            const cycle = this.deleting;

            this.deleting = null;
            this.act(axios.delete(`${this.endpoint}/${cycle.id}`, { data: { group_id: this.groupId } }));
        },

        save() {
            const payload = { ...this.form, group_id: this.groupId };

            this.submit(this.form.id ? axios.put(`${this.endpoint}/${this.form.id}`, payload) : axios.post(this.endpoint, payload));
        },
    },
};
</script>
