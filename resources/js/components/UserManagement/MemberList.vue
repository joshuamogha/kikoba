<template>
    <div class="card">
        <div class="card-header">
            <div class="row align-items-center g-2">
                <div class="col-md-2">
                    <h4 class="mb-0">Members</h4>
                </div>
                <div v-if="groups.length" class="col-md-3">
                    <select :value="currentGroupId" @change="onGroup($event.target.value)" class="form-select" aria-label="Group">
                        <option v-for="group in groups" :key="group.value" :value="group.value">{{ group.label }}</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <SearchInput @search="onSearch" />
                </div>
                <div class="col-md-2">
                    <select v-model="status" @change="getMembers(1)" class="form-select" aria-label="Status">
                        <option value="">All statuses</option>
                        <option value="active">Active</option>
                        <option value="suspended">Suspended</option>
                        <option value="exited">Exited</option>
                    </select>
                </div>
                <div class="col text-md-end">
                    <div v-if="canManage" class="btn-group">
                        <button @click="openAddModal" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Add member</button>
                        <button @click="importModal = true" class="btn btn-outline-primary"><i class="bi bi-upload"></i> Import</button>
                        <button @click="exportModal = true" class="btn btn-success"><i class="bi bi-download"></i> Export</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-bordered align-middle">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Member</th>
                            <th>No.</th>
                            <th>Type</th>
                            <th>Roles</th>
                            <th class="text-end">Shares</th>
                            <th class="text-end">Share amount</th>
                            <th>Status</th>
                            <th>Joined</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(member, index) in members" :key="member.id">
                            <td>{{ (meta.from || 1) + index }}</td>
                            <td>
                                <span class="d-inline-flex align-items-center justify-content-center rounded-circle text-bg-primary fw-semibold me-2"
                                    style="width: 32px; height: 32px; font-size: 12px;">{{ member.initials }}</span>
                                {{ member.name }}
                                <span v-if="member.is_self" class="badge text-bg-light border ms-1">You</span>
                                <span v-if="!member.has_account" class="badge text-bg-light border ms-1"
                                    title="Added by name and phone number; not linked to a registered account">No account</span>
                                <div class="small text-muted">{{ member.phone }}<span v-if="member.email"> &middot; {{ member.email }}</span></div>
                            </td>
                            <td>{{ member.member_number }}</td>
                            <td>{{ member.membership_type.name }}</td>
                            <td>
                                <template v-for="role in member.roles" :key="role.assignment_id">
                                    <span v-if="role.name !== 'Member'" class="badge text-bg-primary me-1">{{ role.name }}</span>
                                </template>
                                <span v-if="!leadershipRoles(member).length" class="text-muted small">Member</span>
                            </td>
                            <td class="text-end">{{ member.shares_count.toLocaleString() }}</td>
                            <td class="text-end">{{ money(member.shares_amount) }}</td>
                            <td>
                                <StatusBadge :status="member.membership_status" />
                                <div v-if="member.exit_reason" class="small text-muted">{{ member.exit_reason }}</div>
                            </td>
                            <td>{{ member.joined_at }}</td>
                            <td>
                                <div class="btn-group">
                                    <a v-if="canManage || member.is_self" :href="`/members/${member.id}`" class="btn btn-info" title="View member">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                    <template v-if="canManage">
                                        <button @click="$refs.actions.openEdit(member)" class="btn btn-secondary" title="Edit member">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <button v-if="member.membership_status === 'active'" @click="$refs.actions.setStatus(member, 'suspended')"
                                            class="btn btn-warning" title="Suspend">
                                            <i class="bi bi-pause-circle"></i>
                                        </button>
                                        <button v-else @click="$refs.actions.setStatus(member, 'active')" class="btn btn-success" title="Reinstate">
                                            <i class="bi bi-play-circle"></i>
                                        </button>
                                    </template>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!members.length">
                            <td :colspan="10" class="text-center text-muted py-4">{{ loaded ? "No members found." : "Loading..." }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="canManage" class="small text-muted mb-0">
                More actions (roles, link to an account, remove from the group, delete) are on each member's page, under the <strong>Actions</strong> tab.
            </p>
        </div>

        <div v-if="meta.total" class="card-footer">
            <Pagination :meta="meta" @change="getMembers" />
        </div>

        <MediumModal v-if="addModal" @close="closeAdd">
            <template v-slot:header>
                <h4>Add member</h4>
            </template>
            <template v-slot:body>
                <label class="form-label">Phone number <small class="text-muted">(or the email of a registered user)</small></label>
                <div class="input-group mb-2">
                    <input v-model="form.login" @keyup.enter="lookup" type="text" class="form-control"
                        :class="{ 'is-invalid': errors.login }" placeholder="e.g. 0712345678" />
                    <button @click="lookup" class="btn btn-outline-secondary" type="button">Check</button>
                    <div v-if="errors.login" class="invalid-feedback">{{ errors.login[0] }}</div>
                </div>

                <div v-if="lookedUp && !preview" class="alert alert-warning py-2">
                    Enter a valid phone number such as 0712345678, or the email of someone who has registered.
                </div>
                <div v-if="preview && preview.already_member" class="alert alert-warning py-2">
                    {{ preview.phone }} already belongs to a member of this group.
                </div>
                <div v-else-if="preview && preview.registered" class="alert alert-success py-2">
                    Registered user <strong>{{ preview.name }}</strong> ({{ preview.phone }}). The membership will be linked to their account.
                </div>
                <div v-else-if="preview" class="alert alert-info py-2">
                    No account uses <strong>{{ preview.phone }}</strong>. They will be added as a member without an account,
                    and you can link an account later.
                </div>

                <template v-if="preview && !preview.already_member">
                    <BaseInput v-model="form.name" label="Full name" :error="errors.name?.[0]" />
                    <BaseSelect v-model="form.membership_type_id" label="Membership type" :options="membershipTypes"
                        :error="errors.membership_type_id?.[0]" />
                    <DatePicker v-model="form.joined_at" label="Joined on" max-date="today" :error="errors.joined_at?.[0]" />
                </template>
            </template>
            <template v-slot:footer>
                <button @click="store" class="btn btn-primary" :disabled="!preview || preview.already_member">Add member</button>
            </template>
        </MediumModal>

        <ExportModal v-if="exportModal" title="Export members" :columns="exportColumns" url="/members/export" :params="exportParams" @close="exportModal = false" />

        <ImportModal v-if="importModal" title="Import members" template-url="/members/import/template" upload-url="/members/import" :group-id="activeGroupId"
            :columns="importColumns" note="Keep the first row as the headings. Up to 500 members per file. People already in the group are skipped. New members get the group's Ordinary Member type and the Member role."
            @close="importModal = false" @imported="getMembers(1)" />

        <MemberActions ref="actions" :group-id="activeGroupId" :membership-types="membershipTypes" :assignable-roles="assignableRoles" :members="members"
            @changed="getMembers(meta.current_page)" @deleted="getMembers(meta.current_page)" />
    </div>
</template>

<script>
import { initialGroup, rememberGroup } from "../../utils/paymentPage";

/**
 * The member list, used on a group's Members tab (given a group-id) and in User Management (given the groups to choose from).
 * Both show the same table with the same actions; what the person may do comes from the server.
 */
export default {
    props: {
        // A fixed group, as on a group's own page.
        groupId: { type: Number, default: null },
        // The groups the person can choose from, as on the User Management page.
        groups: { type: Array, default: () => [] },
    },

    data() {
        return {
            currentGroupId: this.groupId ?? initialGroup(this.groups),
            members: [],
            meta: { current_page: 1, last_page: 1, from: 0, to: 0, total: 0 },
            loaded: false,
            canManage: false,
            membershipTypes: [],
            assignableRoles: [],
            search: "",
            status: "",
            errors: {},
            addModal: false,
            form: { login: "", name: "", membership_type_id: "", joined_at: "" },
            preview: null,
            lookedUp: false,
            importModal: false,
            exportModal: false,
            exportColumns: [],
            importColumns: [
                { name: "name", required: true, description: "The member's full name.", example: "Asha Juma" },
                { name: "phone_number", required: true, description: "A Tanzanian mobile number, written any way: 0712345678, 255712345678 or +255 712 345 678. Spaces and dashes are ignored. A number that belongs to a registered user links to their account.", example: "0712345678" },
            ],
        };
    },

    computed: {
        activeGroupId() {
            return Number(this.currentGroupId) || 0;
        },
        exportParams() {
            return { group_id: this.activeGroupId, q: this.search, status: this.status };
        },
        base() {
            return `/groups/${this.currentGroupId}/members`;
        },
    },

    created() {
        if (this.currentGroupId) {
            this.getMembers();
        } else {
            this.loaded = true;
        }
    },

    methods: {
        getMembers(page = 1) {
            axios
                .get(this.base, { params: { page, q: this.search, status: this.status } })
                .then((response) => {
                    this.members = response.data.data;
                    this.meta = response.data.meta;
                    this.canManage = response.data.can_manage;
                    this.membershipTypes = response.data.options?.membership_types ?? [];
                    this.assignableRoles = response.data.options?.assignable_roles ?? [];
                    this.exportColumns = response.data.options?.export_columns ?? [];
                    this.loaded = true;
                })
                .catch(this.handleError);
        },

        onGroup(id) {
            this.currentGroupId = id;
            rememberGroup(id);
            this.getMembers(1);
        },

        onSearch(query) {
            this.search = query;
            this.getMembers(1);
        },

        leadershipRoles(member) {
            return member.roles.filter((role) => role.name !== "Member");
        },

        openAddModal() {
            this.form = { login: "", name: "", membership_type_id: this.membershipTypes[0]?.value ?? "", joined_at: new Date().toISOString().slice(0, 10) };
            this.preview = null;
            this.lookedUp = false;
            this.errors = {};
            this.addModal = true;
        },

        closeAdd() {
            this.addModal = false;
            this.errors = {};
        },

        lookup() {
            if (!this.form.login.trim()) {
                return;
            }

            this.errors = {};

            axios
                .get(`${this.base}/lookup`, { params: { q: this.form.login } })
                .then((response) => {
                    this.preview = response.data.data;
                    this.lookedUp = true;

                    // Suggest the registered user's name, which the leader can still change.
                    if (this.preview?.registered && !this.form.name) {
                        this.form.name = this.preview.name;
                    }
                })
                .catch(this.handleError);
        },

        store() {
            axios
                .post(this.base, this.form)
                .then((response) => {
                    this.closeAdd();
                    this.$toast.success(response.data.message);
                    this.getMembers(this.meta.current_page);
                })
                .catch(this.handleError);
        },

        money(value) {
            return new Intl.NumberFormat("en-TZ", { maximumFractionDigits: 2 }).format(value ?? 0);
        },

        handleError(error) {
            const data = error.response?.data;

            if (error.response?.status === 422 && data?.errors) {
                this.errors = data.errors;

                return;
            }

            this.$toast.error(data?.error ?? data?.message ?? "Something went wrong. Please try again.");
        },
    },
};
</script>
