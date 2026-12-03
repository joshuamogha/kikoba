<template>
    <div class="card">
        <div class="card-header">
            <div class="row align-items-center g-2">
                <div class="col-md-3">
                    <h4 class="mb-0">All users <span class="badge text-bg-secondary">{{ meta.total }}</span></h4>
                </div>
                <div class="col-md-4">
                    <SearchInput @search="onSearch" />
                </div>
                <div class="col-md-3">
                    <select v-model="groupId" @change="getUsers(1)" class="form-select" aria-label="Group">
                        <option value="">All groups</option>
                        <option value="none">No group</option>
                        <option v-for="group in groups" :key="group.value" :value="group.value">{{ group.label }}</option>
                    </select>
                </div>
                <div v-if="hasFilters" class="col-md-2 text-md-end">
                    <button @click="clearFilters" class="btn btn-outline-secondary" type="button">Clear</button>
                </div>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Phone</th>
                            <th>Email</th>
                            <th class="text-center">Groups</th>
                            <th>Status</th>
                            <th>Last sign in</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="user in users" :key="user.id">
                            <td>
                                <span class="d-inline-flex align-items-center justify-content-center rounded-circle text-bg-primary fw-semibold me-2"
                                    style="width: 32px; height: 32px; font-size: 12px;">{{ user.initials }}</span>
                                {{ user.name }}
                            </td>
                            <td>
                                {{ user.phone }}
                                <i v-if="user.phone_verified" class="bi bi-patch-check-fill text-success" title="Phone verified"></i>
                                <i v-else class="bi bi-exclamation-circle text-warning" title="Phone not verified"></i>
                            </td>
                            <td>
                                {{ user.email }}
                                <template v-if="user.email">
                                    <i v-if="user.email_verified" class="bi bi-patch-check-fill text-success" title="Email verified"></i>
                                    <i v-else class="bi bi-exclamation-circle text-warning" title="Email not verified"></i>
                                </template>
                            </td>
                            <td class="text-center">{{ user.groups_count }}</td>
                            <td>
                                <span class="badge" :class="user.is_active ? 'text-bg-success' : 'text-bg-secondary'">{{ user.is_active ? "Active" : "Inactive" }}</span>
                            </td>
                            <td>{{ user.last_login ?? "Never" }}</td>
                            <td>
                                <div v-if="user.can_verify_phone || user.can_verify_email" class="d-flex flex-wrap gap-1">
                                    <button v-if="user.can_verify_phone" @click="resendCode(user)" class="btn btn-outline-secondary btn-sm" :disabled="busy">
                                        <i class="bi bi-chat-dots"></i> Resend code
                                    </button>
                                    <button v-if="user.can_verify_phone" @click="confirming = { type: 'phone', user }" class="btn btn-outline-success btn-sm" :disabled="busy">
                                        <i class="bi bi-patch-check"></i> Verify phone
                                    </button>
                                    <button v-if="user.can_verify_email" @click="resend(user)" class="btn btn-outline-secondary btn-sm" :disabled="busy">
                                        <i class="bi bi-envelope-arrow-up"></i> Resend link
                                    </button>
                                    <button v-if="user.can_verify_email" @click="confirming = { type: 'email', user }" class="btn btn-outline-success btn-sm" :disabled="busy">
                                        <i class="bi bi-patch-check"></i> Verify email
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!users.length">
                            <td colspan="7" class="text-center text-muted py-4">{{ loaded ? "No users found." : "Loading..." }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div v-if="meta.total" class="card-footer">
            <Pagination :meta="meta" @change="getUsers" />
        </div>

        <ConfirmModal v-if="confirming" @close="confirming = null">
            <template v-slot:header><h4>Verify {{ confirming.type }}</h4></template>
            <template v-slot:body>
                <template v-if="confirming.type === 'phone'">
                    Mark the phone number of <strong>{{ confirming.user.name }}</strong> ({{ confirming.user.phone }}) as verified without a code? Only do this once you
                    have confirmed the number belongs to them: it is how they sign in and receive messages.
                </template>
                <template v-else>
                    Mark the email of <strong>{{ confirming.user.name }}</strong> ({{ confirming.user.email }}) as verified? Only do this once you have confirmed it
                    belongs to them: password reset links are sent to a verified email.
                </template>
            </template>
            <template v-slot:footer><button @click="verify" class="btn btn-success">Verify {{ confirming.type }}</button></template>
        </ConfirmModal>
    </div>
</template>

<script>
export default {
    props: {
        // Every group, to filter the list by.
        groups: { type: Array, default: () => [] },
    },

    data() {
        return {
            users: [],
            meta: { current_page: 1, last_page: 1, from: 0, to: 0, total: 0 },
            loaded: false,
            search: "",
            groupId: "",
            confirming: null,
            busy: false,
        };
    },

    computed: {
        hasFilters() {
            return this.search !== "" || this.groupId !== "";
        },
    },

    created() {
        this.getUsers();
    },

    methods: {
        getUsers(page = 1) {
            axios
                .get("/users", { params: { page, q: this.search, group_id: this.groupId } })
                .then((response) => {
                    this.users = response.data.data;
                    this.meta = response.data.meta;
                    this.loaded = true;
                })
                .catch((error) => this.$toast.error(error.response?.data?.message ?? "Something went wrong. Please try again."));
        },

        onSearch(query) {
            this.search = query;
            this.getUsers(1);
        },

        clearFilters() {
            this.search = "";
            this.groupId = "";
            // The search box keeps its own text, so the page is reloaded to empty it.
            window.location.reload();
        },

        resend(user) {
            this.act(axios.post(`/users/${user.id}/resend-verification`));
        },

        resendCode(user) {
            this.act(axios.post(`/users/${user.id}/resend-phone-code`));
        },

        verify() {
            const { type, user } = this.confirming;

            this.confirming = null;
            this.act(axios.patch(`/users/${user.id}/verify-${type}`));
        },

        act(request) {
            this.busy = true;

            request
                .then((response) => {
                    this.$toast.success(response.data.message);
                    this.getUsers(this.meta.current_page);
                })
                .catch((error) => this.$toast.error(error.response?.data?.message ?? "Something went wrong. Please try again."))
                .finally(() => (this.busy = false));
        },
    },
};
</script>
