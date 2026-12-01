<template>
    <div>
        <div v-for="section in sections" :key="section.title" class="border rounded p-2 mb-3">
            <h6 class="mb-2">{{ section.title }}</h6>
            <div class="row">
                <div v-for="field in section.fields.filter(visible)" :key="field.key" :class="field.wide ? 'col-12' : 'col-md-6'">
                    <DatePicker v-if="field.type === 'date'" v-model="modelValue[field.key]" :label="field.label" :error="error(field.key)" />

                    <BaseSelect v-else-if="field.type === 'select'" v-model="modelValue[field.key]" :label="field.label" :options="field.options"
                        :error="error(field.key)" />

                    <div v-else-if="field.type === 'funds'" class="mb-2">
                        <label class="form-label d-block">{{ field.label }}</label>
                        <div v-for="fund in funds" :key="fund.id" class="row align-items-center g-2 mb-1">
                            <div class="col-md-6">
                                <div class="form-check">
                                    <input :id="`fund-${fund.id}`" type="checkbox" class="form-check-input" :checked="!!choice(fund)" :disabled="fund.is_shares"
                                        @change="toggle(fund, $event.target.checked)" />
                                    <label class="form-check-label" :for="`fund-${fund.id}`">{{ fund.name }}</label>
                                </div>
                                <div v-if="fund.is_shares" class="form-text mt-0">Set under Share capital, so it is not paid twice.</div>
                            </div>
                            <div v-if="choice(fund)" class="col-md-6">
                                <select v-model="choice(fund).amount" class="form-select form-select-sm" :aria-label="`Amount for ${fund.name}`">
                                    <option value="">Choose the amount...</option>
                                    <option value="full">Full amount each member paid</option>
                                    <option v-if="!fund.full_only" value="remaining">Share of what remains after expenses</option>
                                </select>
                            </div>
                        </div>
                        <div v-if="error(field.key)" class="text-danger small">{{ error(field.key) }}</div>
                    </div>

                    <div v-else-if="field.type === 'checks'" class="mb-2">
                        <label class="form-label d-block">{{ field.label }}</label>
                        <div v-for="option in field.options" :key="option.value" class="form-check form-check-inline">
                            <input :id="`${field.key}-${option.value}`" v-model="modelValue[field.key]" :value="option.value" type="checkbox" class="form-check-input" />
                            <label class="form-check-label" :for="`${field.key}-${option.value}`">{{ option.label }}</label>
                        </div>
                        <div v-if="error(field.key)" class="text-danger small">{{ error(field.key) }}</div>
                    </div>

                    <BaseInput v-else v-model="modelValue[field.key]" :type="field.type" :label="field.label" :error="error(field.key)" />

                    <div v-if="effect(field)" class="form-text mt-n1 mb-2">{{ effect(field) }}</div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
const yesNo = [{ value: "1", label: "Yes" }, { value: "0", label: "No" }];
const options = (map) => Object.entries(map).map(([value, label]) => ({ value, label }));
const roles = ["Chairperson", "Vice Chairperson", "Secretary", "Treasurer"].map((role) => ({ value: role, label: role }));
const CHECKS = ["equal_income_categories", "eligible_statuses", "loan_components", "preparer_roles", "approver_roles"];
const BOOLEANS = ["include_loan_penalties", "separate_approver", "allow_partial_payouts"];

export default {
    // The form object to edit; make it with ShareOutSettingsForm.fromSettings().
    props: {
        modelValue: { type: Object, required: true },
        errors: { type: Object, default: () => ({}) },
        isLeader: { type: Boolean, default: false },
        // The group's template has none of the choices that belong to one cycle.
        templateOnly: { type: Boolean, default: false },
        // The group's funds, to choose which are paid back.
        funds: { type: Array, default: () => [] },
        // The group's income types, to choose which are shared equally.
        incomeTypes: { type: Array, default: () => [] },
    },

    // Nothing is chosen in advance: the values come from the group's template or the share out being changed.
    fromSettings(settings) {
        const form = { ...(settings ?? {}) };

        // Replaced by the choice of funds.
        delete form.savings_policy;
        form.paid_funds = (form.paid_funds ?? []).map((choice) => ({ ...choice }));

        CHECKS.forEach((key) => (form[key] = [...(form[key] ?? [])]));
        BOOLEANS.forEach((key) => (form[key] = form[key] === undefined ? "" : Number(form[key]) ? "1" : "0"));

        return form;
    },

    computed: {
        sections() {
            const cycleOnly = ["cutoff_date", "payout_date", "manual_surplus", "manual_surplus_reason"];
            const sections = [
                {
                    title: "Cycle and cutoff",
                    fields: [
                        { key: "cutoff_date", label: "Financial cutoff", type: "date", help: "Shares, money, loans and fines are taken as they stood at the end of this day." },
                        { key: "payout_date", label: "Planned payout date (optional)", type: "date" },
                    ],
                },
                {
                    title: "Profit distribution",
                    fields: [
                        {
                            key: "profit_method", label: "Share the profit by", type: "select",
                            options: options({ paid_shares: "Paid shares", average_monthly_shares: "Average monthly shares", share_days: "Time-weighted shares (share-days)", equal: "Equally among eligible members", none: "No profit distribution" }),
                            effects: {
                                paid_shares: "Each member's shares held at the cutoff.",
                                average_monthly_shares: "The average is the shares of the first months of the cycle divided by that number of months. Choose below what later months add.",
                                share_days: "Shares multiplied by the days they were held, so earlier money earns more.",
                                equal: "The same amount to every eligible member, whatever their shares.",
                                none: "No profit is paid. Capital can still be returned.",
                            },
                        },
                        { key: "averaging_months", label: "Months that count", type: "number", when: (form) => form.profit_method === "average_monthly_shares" },
                        { key: "grace_days", label: "Grace days for late payment", type: "number", when: (form) => form.profit_method === "average_monthly_shares", help: "Days after the last averaging month, and after each later month, in which payment for it is still accepted." },
                        {
                            key: "later_months", label: "Months after those", type: "select", when: (form) => form.profit_method === "average_monthly_shares",
                            options: options({ capped: "Count shares bought, up to the average", excluded: "Capital only, no profit" }),
                            effects: {
                                capped: "A month below the average counts what was bought; a month above it counts the average.",
                                excluded: "Only the averaging months earn profit.",
                            },
                        },
                        { key: "share_scope", label: "Shares that earn profit", type: "select", options: options({ cycle_only: "Bought in this cycle", carried_forward: "Also carried forward from earlier cycles" }) },
                        { key: "eligible_statuses", label: "Members who earn profit", type: "checks", options: options({ active: "Active", suspended: "Suspended", exited: "Exited", pending: "Pending" }), help: "Members left out still get their capital." },
                        { key: "minimum_shares", label: "Minimum qualifying shares", type: "number" },
                    ],
                },
                {
                    title: "Capital and funds",
                    fields: [
                        { key: "share_valuation", label: "Share value", type: "select", options: options({ recorded: "The price paid for each purchase", fixed: "A fixed price" }) },
                        { key: "fixed_share_price", label: "Fixed price", type: "number", when: (form) => form.share_valuation === "fixed", help: "Purchases made at another price block approval: capital is never revalued." },
                        { key: "capital_scope", label: "Capital settled", type: "select", options: options({ cycle_only: "Shares of this cycle", all_held: "All shares still held" }) },
                        {
                            key: "capital_policy", label: "Share capital", type: "select",
                            options: options({ return_all: "Return all", carry_forward: "Carry all forward", percentage: "Return a percentage" }),
                            effects: { return_all: "Members get their capital back.", carry_forward: "Capital stays in the group as shares.", percentage: "Whole shares are returned, rounded down; the rest is carried forward." },
                        },
                        { key: "capital_percentage", label: "Percentage returned", type: "number", when: (form) => form.capital_policy === "percentage" },
                        { key: "paid_funds", label: "Funds paid out", type: "funds", wide: true, help: "Ticked funds are added to the payout: contributions of this cycle up to the cutoff. Unticked funds stay in the group." },
                    ],
                },
                {
                    title: "Income shared equally",
                    fields: [
                        { key: "equal_income_categories", label: "Income types", type: "checks", options: this.incomeTypes, wide: true, help: "Ticked income, less the expenses of its fund, is split equally among members active at the cutoff. It is then not counted as profit, and no reserve is taken from it. Unticked General fund income stays profit." },
                    ],
                },
                {
                    title: "Profit pool and reserve",
                    fields: [
                        { key: "include_loan_penalties", label: "Count loan penalties received as profit", type: "select", options: yesNo },
                        { key: "reserve_policy", label: "Reserve", type: "select", options: options({ none: "None", fixed: "A fixed amount", percentage: "A percentage" }), help: "Taken from the surplus before the profit pool." },
                        { key: "reserve_value", label: "Reserve amount or percentage", type: "number", when: (form) => ["fixed", "percentage"].includes(form.reserve_policy) },
                        { key: "pool_policy", label: "Profit to share", type: "select", options: options({ all: "All that is left", percentage: "A percentage of it", fixed: "A fixed amount" }) },
                        { key: "pool_value", label: "Pool amount or percentage", type: "number", when: (form) => ["fixed", "percentage"].includes(form.pool_policy) },
                        { key: "rounding", label: "Cents left over", type: "select", options: options({ largest_remainder: "Give to the largest remainders", retain: "Keep as undistributed" }) },
                        {
                            key: "payout_rounding", label: "Round each payout to a whole number", type: "select",
                            options: options({ none: "No, keep the cents", nearest: "To the nearest whole number", down: "Down to the whole number" }),
                            effects: {
                                none: "Members are paid the exact net payable.",
                                nearest: "For example 25,304,895.75 is paid as 25,304,896. The total can differ from the pool by a few units; the difference is shown.",
                                down: "The group never pays more than it worked out.",
                            },
                        },
                        { key: "manual_surplus", label: "Surplus entered by hand (optional)", type: "number", when: () => this.isLeader, help: "Replaces the surplus worked out from the records, which is still shown next to it. Leave out income that is ticked to be shared equally." },
                        { key: "manual_surplus_reason", label: "Why, and which records support it", type: "text", wide: true, when: (form) => this.isLeader && !!form.manual_surplus },
                    ],
                },
                {
                    title: "Outstanding loans",
                    fields: [
                        {
                            key: "loan_policy", label: "Loans", type: "select",
                            options: options({ require_repayment: "Repay before payout", deduct: "Deduct from the payout", carry_forward: "Carry forward" }),
                            effects: { require_repayment: "The entitlement is kept, but cannot be paid while the member owes.", deduct: "Recorded as a repayment on approval.", carry_forward: "Nothing is deducted." },
                        },
                        { key: "loan_components", label: "Parts that may be deducted", type: "checks", options: options({ penalty: "Penalty", interest: "Interest", principal: "Principal" }), when: (form) => form.loan_policy === "deduct" },
                        { key: "loan_order", label: "With several loans", type: "select", options: options({ oldest_first: "Oldest first", largest_first: "Largest first" }), when: (form) => form.loan_policy === "deduct" },
                        { key: "offset_limit", label: "Most that may be deducted", type: "select", options: options({ full: "The full eligible balance", fixed: "A fixed amount per member", percentage: "A percentage of the entitlement" }), when: (form) => form.loan_policy === "deduct" },
                        { key: "offset_value", label: "Limit amount or percentage", type: "number", when: (form) => form.loan_policy === "deduct" && ["fixed", "percentage"].includes(form.offset_limit) },
                    ],
                },
                {
                    title: "Approval and payout",
                    fields: [
                        { key: "preparer_roles", label: "Who may prepare", type: "checks", options: roles },
                        { key: "approver_roles", label: "Who may approve", type: "checks", options: roles },
                        { key: "separate_approver", label: "Approver must be a different person", type: "select", options: yesNo },
                        { key: "allow_partial_payouts", label: "Allow part payments", type: "select", options: yesNo },
                    ],
                },
            ];

            return sections
                .map((section) => ({ ...section, fields: section.fields.filter((field) => !this.templateOnly || !cycleOnly.includes(field.key)) }))
                .filter((section) => section.fields.length);
        },
    },

    methods: {
        choice(fund) {
            return this.modelValue.paid_funds.find((choice) => Number(choice.fund_id) === fund.id);
        },

        toggle(fund, ticked) {
            const others = this.modelValue.paid_funds.filter((choice) => Number(choice.fund_id) !== fund.id);

            this.modelValue.paid_funds = ticked ? [...others, { fund_id: fund.id, amount: "" }] : others;
        },

        visible(field) {
            return !field.when || field.when(this.modelValue);
        },

        effect(field) {
            return field.effects?.[this.modelValue[field.key]] ?? field.help;
        },

        error(key) {
            const name = `settings.${key}`;

            return this.errors[name]?.[0] ?? Object.entries(this.errors).find(([field]) => field.startsWith(`${name}.`))?.[1][0] ?? "";
        },
    },
};
</script>
