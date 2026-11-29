<template>
    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center gap-3">
            <h4 class="mb-0 me-auto">Payout tracking</h4>
            <div class="form-check mb-0">
                <input id="unpaid-only" v-model="unpaidOnly" type="checkbox" class="form-check-input" @change="load(1)" />
                <label class="form-check-label" for="unpaid-only">Unpaid only</label>
            </div>
            <a :href="`/groups/${groupId}/share-outs`" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Share outs</a>
        </div>

        <div class="card-body border-bottom">
            <div class="row text-center g-2">
                <div v-for="card in cards" :key="card.label" class="col-6 col-md-3">
                    <div class="text-muted small">{{ card.label }}</div>
                    <div class="fs-5 fw-semibold">{{ money(card.value) }}</div>
                </div>
            </div>
        </div>

        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-bordered align-middle">
                    <thead>
                        <tr>
                            <th>Share out</th>
                            <th>Member</th>
                            <th class="text-end">Net payable</th>
                            <th class="text-end">Paid</th>
                            <th class="text-end">Unpaid</th>
                            <th class="text-end">Capital carried forward</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows" :key="row.id">
                            <td>
                                <a :href="row.share_out.url">{{ row.share_out.number }}</a>
                                <div class="small text-muted">{{ row.share_out.cycle }}</div>
                            </td>
                            <td>{{ row.member.name }}<div class="small text-muted">{{ row.member.member_number }}</div></td>
                            <td class="text-end">{{ money(row.net_payable) }}</td>
                            <td class="text-end">{{ money(row.amount_paid) }}</td>
                            <td class="text-end fw-semibold">{{ money(row.balance) }}</td>
                            <td class="text-end">{{ money(row.capital_carried) }}</td>
                            <td>
                                <StatusBadge :status="row.status" />
                                <div v-if="row.blocked_reason && row.balance > 0" class="small text-danger">{{ row.blocked_reason }}</div>
                            </td>
                        </tr>
                        <tr v-if="!rows.length">
                            <td colspan="7" class="text-center text-muted py-4">{{ loaded ? "Nothing to show." : "Loading..." }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div v-if="meta.total" class="card-footer">
            <Pagination :meta="meta" @change="load" />
        </div>
    </div>
</template>

<script>
export default {
    props: {
        groupId: { type: Number, required: true },
    },

    data() {
        return {
            rows: [],
            totals: { net: 0, paid: 0, unpaid: 0, carried: 0 },
            meta: { current_page: 1, last_page: 1, from: 0, to: 0, total: 0 },
            unpaidOnly: true,
            loaded: false,
        };
    },

    computed: {
        cards() {
            return [
                { label: "Net payable", value: this.totals.net },
                { label: "Paid", value: this.totals.paid },
                { label: "Unpaid", value: this.totals.unpaid },
                { label: "Capital carried forward", value: this.totals.carried },
            ];
        },
    },

    created() {
        this.load();
    },

    methods: {
        load(page = 1) {
            axios
                .get(`/groups/${this.groupId}/share-out-payouts`, { params: { page, unpaid: this.unpaidOnly ? 1 : 0 } })
                .then((response) => {
                    this.rows = response.data.data;
                    this.meta = response.data.meta;
                    this.totals = response.data.totals;
                    this.loaded = true;
                })
                .catch((error) => this.$toast.error(error.response?.data?.message ?? "Something went wrong. Please try again."));
        },

        money(value) {
            return new Intl.NumberFormat("en-TZ", { maximumFractionDigits: 2 }).format(value ?? 0);
        },
    },
};
</script>
