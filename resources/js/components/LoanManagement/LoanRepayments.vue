<template>
    <div class="card">
        <div class="card-header">
            <PaymentToolbar title="Loan repayments" :groups="groups" :group-id="groupId" :statuses="['pending', 'approved']"
                :can-manage="canManage" add-label="Repayment" import-label="Import" @import="importModal = true" @group="onGroup" @search="onSearch" @status="onStatus" @add="openAdd">
                <template v-slot:actions>
                    <button @click="exportModal = true" class="btn btn-success"><i class="bi bi-download"></i> Export</button>
                </template>
            </PaymentToolbar>
        </div>
        <div v-if="totals" class="card-body border-bottom">
            <div class="row text-center">
                <div class="col-4">
                    <div class="text-muted small">Total loan</div>
                    <div class="fs-4 fw-semibold">{{ money(totals.loan) }}</div>
                </div>
                <div class="col-4">
                    <div class="text-muted small">Total repayment</div>
                    <div class="fs-4 fw-semibold">{{ money(totals.repaid) }}</div>
                </div>
                <div class="col-4">
                    <div class="text-muted small">Balance</div>
                    <div class="fs-4 fw-semibold">{{ money(totals.balance) }}</div>
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <table class="table table-striped mb-0 align-middle">
                <thead>
                    <tr><th>#</th><th>Number</th><th>Loan</th><th>Member</th><th class="text-end">Amount</th><th>Split</th><th>Date</th><th>Status</th><th v-if="canManage">Action</th></tr>
                </thead>
                <tbody>
                    <tr v-for="(item, index) in items" :key="item.id">
                        <td>{{ (meta.from || 1) + index }}</td>
                        <td>{{ item.repayment_number }}</td>
                        <td>{{ item.loan_number }}</td>
                        <td>{{ item.member }}</td>
                        <td class="text-end">{{ money(item.amount) }}<div class="small text-muted">{{ item.is_share_out_offset ? "Share-out deduction" : item.payment_method }}</div></td>
                        <td class="small">
                            <div v-if="item.status === 'approved'">Principal {{ money(item.principal_amount) }}</div>
                            <div v-if="item.status === 'approved'">Interest {{ money(item.interest_amount) }}</div>
                            <div v-if="item.status === 'approved' && item.penalty_amount">Penalty {{ money(item.penalty_amount) }}</div>
                        </td>
                        <td>{{ item.payment_date }}</td>
                        <td><StatusBadge :status="item.status" /></td>
                        <td v-if="canManage">
                            <div class="btn-group">
                                <button v-if="item.status === 'pending'" @click="approve(item)" class="btn btn-success" title="Approve"><i class="bi bi-check-lg"></i></button>
                                <button v-if="!item.is_share_out_offset" @click="openEdit(item)" class="btn btn-secondary" title="Edit"><i class="bi bi-pencil"></i></button>
                                <button v-if="!item.is_share_out_offset" @click="deleting = item" class="btn btn-danger" title="Delete"><i class="bi bi-trash"></i></button>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!items.length"><td :colspan="canManage ? 9 : 8" class="text-center text-muted py-4">{{ emptyMessage }}</td></tr>
                </tbody>
            </table>
        </div>
        <div v-if="meta.total" class="card-footer"><Pagination :meta="meta" @change="load" /></div>

        <MediumModal v-if="editModal" @close="closeEdit">
            <template v-slot:header><h4>Edit repayment {{ editing.repayment_number }}</h4></template>
            <template v-slot:body>
                <p class="small text-muted">Loan {{ editing.loan_number }} &middot; {{ editing.member }}<span v-if="editing.status === 'approved'">. This repayment is approved, so the loan's installments and balance are recalculated when you save.</span></p>
                <div class="row">
                    <div class="col-md-6"><DatePicker v-model="editing.payment_date" label="Date" :error="errors.payment_date?.[0]" /></div>
                    <div class="col-md-6"><BaseInput v-model="editing.amount" type="number" min="0" step="0.01" label="Amount" :error="errors.amount?.[0]" /></div>
                    <div class="col-md-6"><BaseSelect v-model="editing.payment_method_id" label="Payment method" :options="options.payment_methods" :error="errors.payment_method_id?.[0]" /></div>
                    <div class="col-md-6"><BaseInput v-model="editing.external_reference" label="Reference (optional)" :error="errors.external_reference?.[0]" /></div>
                </div>
            </template>
            <template v-slot:footer><button @click="update" class="btn btn-primary" :disabled="saving">Update</button></template>
        </MediumModal>

        <ConfirmModal v-if="deleting" @close="deleting = null">
            <template v-slot:header><h4>Alert</h4></template>
            <template v-slot:body>
                Delete repayment {{ deleting.repayment_number }} ({{ money(deleting.amount) }} on {{ deleting.payment_date }})?
                <span v-if="deleting.status === 'approved'"> It is approved, so its payment transaction is removed and the loan's installments, balance and status are recalculated.</span>
            </template>
            <template v-slot:footer><button @click="destroy" class="btn btn-danger">Delete</button></template>
        </ConfirmModal>

        <LargeModal v-if="formModal" @close="closeModal">
            <template v-slot:header><h4>Add repayment</h4></template>
            <template v-slot:body>
                <div class="row">
                    <div class="col-md-6"><BaseSelect v-model="form.loan_id" label="Loan" :options="options.loans" :error="errors.loan_id?.[0]" /></div>
                    <div class="col-md-6"><BaseSelect v-model="form.payment_method_id" label="Payment method" :options="options.payment_methods" :error="errors.payment_method_id?.[0]" /></div>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-2 mb-1">
                    <label class="form-label mb-0">Payments for this loan <small class="text-muted">(add a row for each date)</small></label>
                    <button @click="addPayment" type="button" class="btn btn-outline-secondary"><i class="bi bi-plus-lg"></i> Add another payment</button>
                </div>
                <div v-for="(payment, index) in form.payments" :key="index" class="row g-2 align-items-start border rounded pt-2 px-2 pb-0 mb-2">
                    <div class="col-md-4"><DatePicker v-model="payment.payment_date" label="Date" :error="errors[`payments.${index}.payment_date`]?.[0] ?? (index === 0 ? errors.payment_date?.[0] : '')" /></div>
                    <div class="col-md-3"><BaseInput v-model="payment.amount" type="number" min="0" step="0.01" label="Amount" :error="errors[`payments.${index}.amount`]?.[0] ?? (index === 0 ? errors.amount?.[0] : '')" /></div>
                    <div class="col-md-4"><BaseInput v-model="payment.external_reference" label="Reference (optional)" :error="errors[`payments.${index}.external_reference`]?.[0]" /></div>
                    <div class="col-md-1 d-flex align-items-center pt-3">
                        <button v-if="form.payments.length > 1" @click="removePayment(index)" type="button" class="btn btn-outline-danger" title="Remove this payment"><i class="bi bi-trash"></i></button>
                    </div>
                </div>
                <div v-if="errors.payments?.[0]" class="text-danger small mb-1">{{ errors.payments[0] }}</div>
                <p class="small mb-0" :class="overBalance ? 'text-danger' : 'text-muted'">
                    Total of these payments: {{ money(paymentsTotal) }}<span v-if="selectedLoan"> &middot; the loan still owes {{ money(selectedLoan.balance) }}<span v-if="!overBalance">, {{ money(selectedLoan.balance - paymentsTotal) }} would remain</span><span v-else> (more than it owes)</span></span>
                </p>
            </template>
            <template v-slot:footer><button @click="save" class="btn btn-primary" :disabled="saving">Save</button></template>
        </LargeModal>

        <ExportModal v-if="exportModal" title="Export loan repayments" :columns="options.export_columns ?? []" url="/loan-repayments/export" :params="{ group_id: groupId, q: search, status }" @close="exportModal = false" />

        <ImportModal v-if="importModal" title="Import loan repayments" template-url="/loan-repayments/import/template" upload-url="/loan-repayments/import" :group-id="groupId"
            :fields="importFields" :columns="importColumns" key-label="Loan number"
            note="The template lists the group's open loans with their loan number, member and balance: fill in the amount, date and receipt for the repayments you have (the member and balance columns are only for reference). Rows are applied in date order, each as an approved repayment that pays the oldest installments first (penalty, then interest, then principal). A repayment cannot be more than the loan still owes, cannot be dated before the loan was disbursed, and a receipt that is already recorded is skipped, so the same file can be uploaded again safely. Import repayments before the daily overdue check runs on newly imported loans, or penalties will be added for installments that were really paid. Up to 500 rows per file."
            @close="importModal = false" @imported="load(1)" />
    </div>
</template>

<script>
import paymentPage from "../../utils/paymentPage";

export default {
    mixins: [paymentPage],

    data() {
        return {
            endpoint: "/loan-repayments",
            editModal: false,
            editing: {},
            deleting: null,
            importModal: false,
            exportModal: false,
            importColumns: [
                { name: "loan_number", required: true, description: "The loan number from the Loans page, e.g. LN-2026-000012. It identifies the loan and its member.", example: "LN-2026-000012" },
                { name: "amount", required: true, description: "The amount the member paid. It cannot be more than the loan's outstanding balance.", example: "50000" },
                { name: "payment_date", required: true, description: "The date paid, e.g. 15/12/2025 08:32:47 or 2025-12-15 (the time is optional). Not before the loan was disbursed and not in the future.", example: "2026-02-05" },
                { name: "receipt", required: false, description: "The receipt number. It is unique: a receipt already recorded is skipped. Without one, the same loan, date and amount counts as a duplicate.", example: "RCT-0001" },
            ],
        };
    },

    computed: {
        selectedLoan() {
            return (this.options.loans ?? []).find((loan) => String(loan.value) === String(this.form.loan_id)) ?? null;
        },
        paymentsTotal() {
            return (this.form.payments ?? []).reduce((sum, payment) => sum + (Number(payment.amount) || 0), 0);
        },
        overBalance() {
            return this.selectedLoan !== null && Math.round(this.paymentsTotal * 100) > Math.round(this.selectedLoan.balance * 100);
        },
        importFields() {
            return [{ name: "payment_method_id", label: "Payment method (default: Cash)", type: "select", placeholder: "Cash / the group's first method", options: this.options.payment_methods ?? [] }];
        },
    },

    methods: {
        approve(item) {
            this.act(axios.patch(`${this.endpoint}/${item.id}/approve`));
        },

        openEdit(item) {
            this.editing = {
                id: item.id,
                repayment_number: item.repayment_number,
                loan_number: item.loan_number,
                member: item.member,
                status: item.status,
                payment_date: item.payment_date,
                amount: item.amount,
                payment_method_id: item.payment_method_id,
                external_reference: item.external_reference ?? "",
            };
            this.errors = {};
            this.editModal = true;
        },

        closeEdit() {
            this.editModal = false;
            this.errors = {};
        },

        update() {
            const { payment_date, amount, payment_method_id, external_reference } = this.editing;

            this.saving = true;
            this.errors = {};

            axios
                .put(`${this.endpoint}/${this.editing.id}`, { payment_date, amount, payment_method_id, external_reference, group_id: this.groupId })
                .then((response) => {
                    this.closeEdit();
                    this.$toast.success(response.data.message);
                    this.load(this.meta.current_page);
                })
                .catch(this.handleError)
                .finally(() => (this.saving = false));
        },

        destroy() {
            const item = this.deleting;

            this.deleting = null;
            this.act(axios.delete(`${this.endpoint}/${item.id}`, { data: { group_id: this.groupId } }));
        },

        openAdd() {
            this.openForm({ loan_id: "", payment_method_id: "", payments: [this.blankPayment()] });
        },

        blankPayment() {
            return { payment_date: new Date().toISOString().slice(0, 10), amount: "", external_reference: "" };
        },

        addPayment() {
            this.form.payments.push(this.blankPayment());
        },

        removePayment(index) {
            this.form.payments.splice(index, 1);
        },

        save() {
            this.submit(axios.post(this.endpoint, { ...this.form, group_id: this.groupId }));
        },
    },
};
</script>
