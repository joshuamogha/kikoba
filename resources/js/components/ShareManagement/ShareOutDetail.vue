<template>
    <div v-if="shareOut">
        <div class="card mb-3">
            <div class="card-header d-flex flex-wrap align-items-center gap-2">
                <div class="me-auto">
                    <h4 class="mb-0">
                        {{ shareOut.share_out_number }}
                        <StatusBadge :status="shareOut.status" class="ms-1" />
                        <StatusBadge v-if="shareOut.status === 'posted'" :status="shareOut.payout_status" class="ms-1" />
                    </h4>
                    <div class="small text-muted">
                        {{ shareOut.cycle.name }} &middot; {{ shareOut.cycle.start_date }} to {{ shareOut.cycle.end_date }}
                        &middot; calculated {{ shareOut.calculation_date }}
                        <span v-if="shareOut.approved_at">&middot; approved {{ shareOut.approved_at }}</span>
                        <span v-if="shareOut.posted_at"> &middot; posted {{ shareOut.posted_at }}</span>
                        <span v-if="shareOut.reversed_at"> &middot; reversed {{ shareOut.reversed_at }}</span>
                    </div>
                </div>
                <a :href="`/groups/${groupId}/share-outs`" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left"></i> All share outs
                </a>
                <a :href="`${base}/distribution-report`" target="_blank" class="btn btn-outline-primary">
                    <i class="bi bi-file-earmark-bar-graph"></i> Distribution report
                </a>
                <div class="btn-group">
                    <a v-for="format in ['xlsx', 'pdf', 'csv']" :key="format" :href="`${base}/export?format=${format}`" class="btn btn-outline-secondary"
                        :target="format === 'pdf' ? '_blank' : null">
                        {{ format === "xlsx" ? "Excel" : format.toUpperCase() }}
                    </a>
                </div>
                <button v-if="canManage && shareOut.status === 'posted'" @click="openConfirm('reverse')" class="btn btn-outline-danger" :disabled="busy">
                    <i class="bi bi-arrow-counterclockwise"></i> Reverse
                </button>
                <template v-if="canManage && shareOut.status === 'approved'">
                    <button @click="openConfirm('post')" class="btn btn-success" :disabled="busy">
                        <i class="bi bi-journal-check"></i> Post
                    </button>
                    <button @click="openConfirm('withdraw')" class="btn btn-outline-danger" :disabled="busy">
                        <i class="bi bi-arrow-counterclockwise"></i> Withdraw approval
                    </button>
                </template>
                <template v-if="canManage && isOpen">
                    <button @click="recalculate" class="btn btn-secondary" :disabled="busy">
                        <i class="bi bi-arrow-repeat"></i> Recalculate
                    </button>
                    <button @click="openSettings" class="btn btn-outline-primary" :disabled="busy">
                        <i class="bi bi-sliders"></i> Settings
                    </button>
                    <button v-if="shareOut.status === 'previewed'" @click="openConfirm('approve')" class="btn btn-success"
                        :disabled="busy || isStale || shareOut.blockers.length > 0">
                        <i class="bi bi-check2-circle"></i> Approve
                    </button>
                    <button @click="openConfirm('delete')" class="btn btn-danger" :disabled="busy">
                        <i class="bi bi-trash"></i> Delete
                    </button>
                </template>
            </div>

            <div class="card-body">
                <div class="row g-3 text-center">
                    <div v-for="card in cards" :key="card.label" class="col-6 col-md-3">
                        <div class="border rounded p-2 h-100">
                            <div class="small text-muted">{{ card.label }}</div>
                            <div class="fw-semibold fs-5">{{ money(card.value) }}</div>
                        </div>
                    </div>
                </div>
                <div v-if="shareOut.blockers.length" class="alert alert-danger mt-3 mb-0 py-2">
                    <strong>This cannot be approved yet:</strong>
                    <ul class="mb-0">
                        <li v-for="blocker in shareOut.blockers" :key="blocker">{{ blocker }}</li>
                    </ul>
                </div>
                <div v-if="isStale || (canManage && shareOut.status === 'draft')" class="alert alert-warning mt-3 mb-0 py-2">
                    These figures are out of date. Recalculate before approving.
                </div>
                <div v-if="shareOut.status === 'reversed'" class="alert alert-secondary mt-3 mb-0 py-2">
                    Reversed: {{ shareOut.reversal_reason }}. Its figures are kept for the record; nothing is owed on it.
                </div>
                <div v-if="shareOut.discrepancies.length" class="alert alert-danger mt-3 mb-0 py-2">
                    <strong>Nothing was posted. Review these differences, then withdraw the approval and recalculate:</strong>
                    <ul class="mb-0">
                        <li v-for="difference in shareOut.discrepancies" :key="difference">{{ difference }}</li>
                    </ul>
                </div>
                <div v-if="shareOut.status === 'approved'" class="alert alert-info mt-3 mb-0 py-2">
                    Approved and frozen. Post it to record the share returns and deductions; members can be paid after that.
                </div>
                <div v-if="rules.length" class="small text-muted mt-3">
                    <span v-for="rule in rules" :key="rule" class="badge text-bg-light border me-1">{{ rule }}</span>
                </div>
                <div v-if="shareOut.status === 'previewed' && !isStale" class="alert alert-info mt-3 mb-0 py-2">
                    This is a preview: nothing is recorded. Check the figures, then approve it.
                </div>
            </div>
        </div>

        <div v-if="reconciliation" class="card mb-3">
            <div class="card-header">
                <h5 class="mb-0">Reconciliation</h5>
            </div>
            <ul class="list-group list-group-flush small">
                <li v-for="check in reconciliation.checks" :key="check.label" class="list-group-item d-flex justify-content-between">
                    <span>
                        <i class="bi me-1" :class="check.ok ? 'bi-check-circle text-success' : 'bi-x-circle text-danger'"></i>
                        {{ check.label }}
                    </span>
                    <span>{{ money(check.parts) }} / {{ money(check.total) }}</span>
                </li>
                <li class="list-group-item d-flex justify-content-between">
                    <span>
                        <i class="bi me-1" :class="reconciliation.cash_available >= reconciliation.unpaid ? 'bi-check-circle text-success' : 'bi-exclamation-triangle text-warning'"></i>
                        Cash available / still unpaid
                    </span>
                    <span>{{ money(reconciliation.cash_available) }} / {{ money(reconciliation.unpaid) }}</span>
                </li>
            </ul>
        </div>

        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">{{ canManage ? "Members" : "Your share" }}</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped table-bordered align-middle">
                        <thead>
                            <tr>
                                <th>Member</th>
                                <th class="text-end">Savings</th>
                                <th class="text-end">Other funds</th>
                                <th class="text-end">Income share</th>
                                <th class="text-end">Shares</th>
                                <th class="text-end">Capital back</th>
                                <th class="text-end">Carried forward</th>
                                <th class="text-end">Profit</th>
                                <th class="text-end">Loan owed</th>
                                <th class="text-end">Loan deducted</th>
                                <th class="text-end">Fines owed</th>
                                <th class="text-end">Fines deducted</th>
                                <th class="text-end">Net payable</th>
                                <th class="text-end">To pay (rounded)</th>
                                <th class="text-end">Paid</th>
                                <th>Status</th>
                                <th v-if="canManage && shareOut.status === 'posted'">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="row in shareOut.members" :key="row.id">
                                <tr>
                                    <td>
                                        {{ row.member.name }}
                                        <span v-if="row.member.is_self" class="badge text-bg-light border ms-1">You</span>
                                        <div class="small text-muted">
                                            {{ row.member.member_number }} &middot;
                                            <a :href="`${base}/export?format=pdf&member_share_out_id=${row.id}`" target="_blank">Statement</a>
                                        </div>
                                    </td>
                                    <td class="text-end">{{ money(row.savings) }}</td>
                                    <td class="text-end">{{ money(row.other_entitlements) }}</td>
                                    <td class="text-end">{{ money(row.shared_income) }}</td>
                                    <td class="text-end">
                                        {{ row.shares }}
                                        <div v-if="shareOut.settings?.profit_method === 'average_monthly_shares'" class="small text-muted">
                                            average {{ row.breakdown?.qualifying_shares }}
                                            <div v-if="row.breakdown?.counted_shares !== undefined">{{ row.breakdown.counted_shares }} counted for profit</div>
                                        </div>
                                        <div v-else-if="shareOut.settings?.profit_method === 'share_days'" class="small text-muted">{{ row.profit_weight }} share-days</div>
                                    </td>
                                    <td class="text-end">{{ money(row.share_value) }}</td>
                                    <td class="text-end">{{ money(row.capital_carried) }}</td>
                                    <td class="text-end">{{ money(row.profit) }}</td>
                                    <td class="text-end">{{ money(row.outstanding_loan) }}</td>
                                    <td class="text-end">{{ money(row.loan_deduction) }}</td>
                                    <td class="text-end">{{ money(row.outstanding_fines) }}</td>
                                    <td class="text-end">{{ money(row.fine_deduction) }}</td>
                                    <td class="text-end">{{ money(row.net_payable) }}</td>
                                    <td class="text-end fw-semibold">{{ money(row.payout_amount) }}</td>
                                    <td class="text-end">{{ money(row.amount_paid) }}</td>
                                    <td>
                                        <StatusBadge :status="row.status" />
                                        <div v-if="row.blocked_reason" class="small text-danger">{{ row.blocked_reason }}</div>
                                    </td>
                                    <td v-if="canManage && shareOut.status === 'posted'">
                                        <button v-if="row.balance > 0 && !row.blocked_reason" @click="openPayment(row)" class="btn btn-primary"
                                            title="Record payment">
                                            <i class="bi bi-cash-coin"></i>
                                        </button>
                                    </td>
                                </tr>
                                <tr v-for="payment in row.payments" :key="payment.id" class="table-light small">
                                    <td colspan="2" class="ps-4 text-muted">
                                        <i class="bi bi-arrow-return-right"></i> {{ payment.payment_number }}
                                    </td>
                                    <td colspan="11">
                                        {{ payment.payment_date }} &middot; {{ payment.method }}
                                        <span v-if="payment.reference" class="text-muted">&middot; {{ payment.reference }}</span>
                                    </td>
                                    <td></td>
                                    <td class="text-end" :class="{ 'text-decoration-line-through': payment.status === 'reversed' }">{{ money(payment.amount) }}</td>
                                    <td :colspan="canManage && shareOut.status === 'posted' ? 2 : 1">
                                        <StatusBadge v-if="payment.status === 'reversed'" status="reversed" />
                                        <button v-else-if="canManage && shareOut.status === 'posted'" @click="openConfirm('reversePayment', payment)"
                                            class="btn btn-sm btn-outline-danger" title="Reverse this payment">
                                            <i class="bi bi-arrow-counterclockwise"></i>
                                        </button>
                                    </td>
                                </tr>
                            </template>
                            <tr v-if="!shareOut.members.length">
                                <td :colspan="17" class="text-center text-muted py-4">
                                    {{ canManage ? "No members in this share out." : "You are not part of this share out." }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <MediumModal v-if="paying" @close="paying = null">
            <template v-slot:header>
                <h4>Pay {{ paying.member.name }}</h4>
            </template>
            <template v-slot:body>
                <p class="text-muted">Still owed: <strong>{{ money(paying.balance) }}</strong></p>
                <BaseInput v-model="payment.amount" label="Amount" type="number" :error="errors.amount?.[0]" />
                <BaseSelect v-model="payment.payment_method_id" label="Payment method" :options="methodOptions"
                    :error="errors.payment_method_id?.[0]" />
                <DatePicker v-model="payment.payment_date" label="Paid on" max-date="today" :error="errors.payment_date?.[0]" />
                <BaseInput v-model="payment.external_reference" label="Reference (optional)"
                    :error="errors.external_reference?.[0]" />
                <div v-if="errors.member_share_out_id" class="text-danger small">{{ errors.member_share_out_id[0] }}</div>
            </template>
            <template v-slot:footer>
                <button @click="pay" class="btn btn-primary" :disabled="busy">Record payment</button>
            </template>
        </MediumModal>

        <LargeModal v-if="editing" @close="editing = null">
            <template v-slot:header>
                <h4>Share out settings</h4>
            </template>
            <template v-slot:body>
                <div v-if="errors.settings" class="text-danger small">{{ errors.settings[0] }}</div>
                <ShareOutSettingsForm :model-value="editing" :errors="errors" :is-leader="isLeader" :funds="funds" :income-types="incomeTypes" />
                <div v-if="isLeader" class="form-check">
                    <input id="save-template" v-model="saveAsTemplate" type="checkbox" class="form-check-input" />
                    <label class="form-check-label" for="save-template">Save these settings as the group's template</label>
                </div>
            </template>
            <template v-slot:footer>
                <button @click="saveSettings" class="btn btn-primary" :disabled="busy">Recalculate</button>
            </template>
        </LargeModal>

        <div v-if="shareOut.history?.length" class="card mt-3">
            <div class="card-header">
                <h5 class="mb-0">History</h5>
            </div>
            <ul class="list-group list-group-flush small">
                <li v-for="event in shareOut.history" :key="event.id" class="list-group-item">
                    <span class="text-capitalize fw-semibold">{{ event.action }}</span> by {{ event.by }} &middot; {{ event.at }}
                    <div v-if="event.note" class="text-muted">{{ event.note }}</div>
                </li>
            </ul>
        </div>

        <ConfirmModal v-if="confirm" @close="confirm = null">
            <template v-slot:header>
                <h4>{{ confirmations[confirm].title }}</h4>
            </template>
            <template v-slot:body>
                <p>{{ confirmations[confirm].text }}</p>
                <BaseInput v-if="confirmations[confirm].needsReason" v-model="reason" label="Reason" :error="errors.reason?.[0]" />
            </template>
            <template v-slot:footer>
                <button @click="runConfirmed" class="btn" :class="`btn-${confirmations[confirm].color}`" :disabled="busy">
                    {{ confirmations[confirm].button }}
                </button>
            </template>
        </ConfirmModal>
    </div>
    <div v-else class="text-center text-muted py-5">Loading...</div>
</template>

<script>
import ShareOutSettingsForm from "./ShareOutSettingsForm.vue";

export default {
    props: {
        groupId: { type: Number, required: true },
        shareOutId: { type: Number, required: true },
        canManage: { type: Boolean, default: false },
        isLeader: { type: Boolean, default: false },
        funds: { type: Array, default: () => [] },
        incomeTypes: { type: Array, default: () => [] },
        paymentMethods: { type: Array, default: () => [] },
    },

    data() {
        return {
            shareOut: null,
            busy: false,
            errors: {},
            confirm: null,
            isStale: false,
            reconciliation: null,
            reversing: null,
            reason: "",
            confirmations: {
                approve: { title: "Approve share out", text: "The figures are frozen as shown. Nothing is recorded until you post it.", button: "Approve", color: "success" },
                post: { title: "Post share out", text: "The share returns, loan deductions and fine deductions are recorded. This cannot be edited afterwards.", button: "Post", color: "success" },
                reverse: { title: "Reverse share out", text: "Shares are held again and the loan and fine deductions are owed again. Payments must be reversed first.", button: "Reverse", color: "danger", needsReason: true },
                reversePayment: { title: "Reverse payment", text: "The money counts as still in the group and still owed to the member.", button: "Reverse payment", color: "danger", needsReason: true },
                withdraw: { needsReason: true, title: "Withdraw approval", text: "Nothing has been recorded yet. The share out becomes a draft again.", button: "Withdraw", color: "danger" },
                delete: { title: "Delete share out", text: "It will be removed. You can calculate the cycle again afterwards.", button: "Delete", color: "danger" },
            },
            paying: null,
            editing: null,
            saveAsTemplate: false,
            payment: { amount: "", payment_method_id: "", payment_date: "", external_reference: "" },
        };
    },

    computed: {
        isOpen() {
            return ["draft", "previewed"].includes(this.shareOut.status);
        },
        base() {
            return `/groups/${this.groupId}/share-outs/${this.shareOutId}`;
        },
        methodOptions() {
            return this.paymentMethods.map((method) => ({ value: method.id, label: method.name }));
        },
        rules() {
            const settings = this.shareOut.settings;

            if (!settings) {
                return [];
            }

            const words = (value) => String(value).replaceAll("_", " ");

            return [
                `Cutoff ${this.shareOut.cutoff_date}`,
                this.shareOut.payout_date && `Payout planned ${this.shareOut.payout_date}`,
                `Profit: ${words(settings.profit_method)}`,
                `Capital: ${words(settings.capital_policy)}`,
                `Payout rounding: ${words(settings.payout_rounding ?? "none")}`,
                `Loans: ${words(settings.loan_policy)}`,
                `Income shared equally: ${(settings.equal_income_categories ?? []).map((id) => this.incomeTypes.find((type) => type.value === Number(id))?.label).join(", ") || "none"}`,
                `Funds paid out: ${(settings.paid_funds ?? []).map((choice) => this.funds.find((fund) => fund.id === Number(choice.fund_id))?.name).join(", ") || "none"}`,
                settings.manual_surplus && `Surplus entered by hand: ${settings.manual_surplus_reason}`,
            ].filter(Boolean);
        },
        cards() {
            const totals = this.shareOut.totals;

            return [
                { label: "Total savings", value: totals.savings },
                { label: "Other funds", value: totals.other_funds },
                { label: "Income shared equally", value: totals.shared_income },
                { label: "Undistributed shared income", value: totals.undistributed_income },
                { label: "Rounding difference", value: totals.rounding_difference },
                { label: "Amount to pay", value: totals.payout },
                { label: "Share value", value: totals.share_value },
                { label: "Profit to share", value: totals.distributable_profit },
                { label: "To distribute", value: totals.distributable },
                { label: "Interest income", value: totals.interest_income },
                { label: "Fine income", value: totals.fine_income },
                { label: "Other income", value: totals.other_income },
                { label: "Expenses", value: totals.expenses },
                { label: "Surplus from records", value: totals.computed_surplus },
                { label: "Reserve", value: totals.reserve },
                { label: "Undistributed profit", value: totals.undistributed },
                { label: "Capital carried forward", value: totals.capital_carried },
            ];
        },
    },

    created() {
        this.load();
    },

    methods: {
        load() {
            axios
                .get(this.base)
                .then((response) => {
                    this.shareOut = response.data.data;
                    this.isStale = response.data.is_stale ?? false;
                    this.reconciliation = response.data.reconciliation ?? null;
                })
                .catch(this.handleError);
        },

        money(value) {
            return new Intl.NumberFormat("en-TZ", { maximumFractionDigits: 2 }).format(value ?? 0);
        },

        send(request, after) {
            this.busy = true;

            return request
                .then((response) => {
                    this.$toast.success(response.data.message);
                    this.confirm = null;
                    this.paying = null;
                    after?.();
                    this.load();
                })
                .catch(this.handleError)
                .finally(() => (this.busy = false));
        },

        openSettings() {
            this.errors = {};
            this.saveAsTemplate = false;
            this.editing = ShareOutSettingsForm.fromSettings(this.shareOut.settings);
        },

        saveSettings() {
            this.send(axios.put(this.base, { settings: this.editing, save_as_template: this.saveAsTemplate }), () => (this.editing = null));
        },

        recalculate() {
            this.send(axios.put(this.base, { calculation_date: new Date().toISOString().slice(0, 10) }));
        },

        openConfirm(action, payment = null) {
            this.reversing = payment;
            this.errors = {};
            this.reason = "";
            this.confirm = action;
        },

        runConfirmed() {
            const requests = {
                approve: () => this.send(axios.patch(`${this.base}/approve`)),
                post: () => this.send(axios.patch(`${this.base}/post`)),
                withdraw: () => this.send(axios.patch(`${this.base}/withdraw`, { reason: this.reason })),
                reverse: () => this.send(axios.patch(`${this.base}/reverse`, { reason: this.reason })),
                reversePayment: () => this.send(axios.patch(`${this.base}/payments/${this.reversing.id}/reverse`, { reason: this.reason })),
                delete: () => this.send(axios.delete(this.base), () => (window.location.href = `/groups/${this.groupId}/share-outs`)),
            };

            requests[this.confirm]();
        },

        openPayment(row) {
            this.paying = row;
            this.errors = {};
            this.payment = {
                amount: row.balance,
                payment_method_id: this.methodOptions[0]?.value ?? "",
                payment_date: new Date().toISOString().slice(0, 10),
                external_reference: "",
            };
        },

        pay() {
            this.send(axios.post(`${this.base}/payments`, { ...this.payment, member_share_out_id: this.paying.id }));
        },

        handleError(error) {
            const data = error.response?.data;

            if (error.response?.status === 422 && data?.errors) {
                this.errors = data.errors;

                if (data.errors.status || data.errors.financial_cycle_id) {
                    this.confirm = null;
                    this.$toast.error(data.message);
                    this.load();
                }

                return;
            }

            this.$toast.error(data?.message ?? "Something went wrong. Please try again.");
        },
    },
};
</script>
