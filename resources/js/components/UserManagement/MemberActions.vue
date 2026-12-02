<template>
    <div>
        <MediumModal v-if="editModal" @close="closeModals">
            <template v-slot:header>
                <h4>Edit {{ editing.name }}</h4>
            </template>
            <template v-slot:body>
                <BaseInput v-model="editing.name" label="Full name" :error="errors.name?.[0]" />
                <BaseInput v-model="editing.phone_number" label="Phone number" :disabled="editing.has_account"
                    :error="errors.phone_number?.[0]" />
                <small v-if="editing.has_account" class="text-muted d-block mb-2">
                    This member has an account, so the phone number is managed by their account.
                </small>
                <BaseSelect v-model="editing.membership_type_id" label="Membership type" :options="membershipTypes"
                    :error="errors.membership_type_id?.[0]" />
            </template>
            <template v-slot:footer>
                <button @click="update" class="btn btn-primary">Update</button>
            </template>
        </MediumModal>

        <MediumModal v-if="linkModal" @close="closeModals">
            <template v-slot:header>
                <h4>Link {{ linking.name }} to an account</h4>
            </template>
            <template v-slot:body>
                <p class="text-muted">
                    If this person has registered, enter the phone number or email of their account.
                    They will then be able to sign in and see this group. Check it is really them before linking.
                </p>
                <label class="form-label">Phone number or email of the account</label>
                <div class="input-group mb-2">
                    <input v-model="linkLogin" @keyup.enter="lookupLink" type="text" class="form-control"
                        :class="{ 'is-invalid': errors.login }" />
                    <button @click="lookupLink" class="btn btn-outline-secondary" type="button">Check</button>
                    <div v-if="errors.login" class="invalid-feedback">{{ errors.login[0] }}</div>
                </div>
                <div v-if="linkLooked && !linkPreview?.registered" class="alert alert-warning py-2">
                    No registered user matches that exactly.
                </div>
                <div v-else-if="linkPreview" class="alert alert-success py-2">
                    <strong>{{ linkPreview.name }}</strong> ({{ linkPreview.phone }})
                </div>
            </template>
            <template v-slot:footer>
                <button @click="link" class="btn btn-primary" :disabled="!linkPreview?.registered || linkPreview.already_member">Link account</button>
            </template>
        </MediumModal>

        <MediumModal v-if="exitModal" @close="closeModals">
            <template v-slot:header>
                <h4>Remove {{ exiting.name }}</h4>
            </template>
            <template v-slot:body>
                <p>They will leave the group and all their roles end. Their records are kept.</p>
                <BaseInput v-model="exitReason" label="Reason (optional)" :error="errors.reason?.[0]" />
            </template>
            <template v-slot:footer>
                <button @click="confirmExit" class="btn btn-danger">Remove</button>
            </template>
        </MediumModal>

        <ConfirmModal v-if="deleting" @close="deleting = null">
            <template v-slot:header><h4>Alert</h4></template>
            <template v-slot:body>
                Delete {{ deleting.name }} ({{ deleting.member_number }})? Only members with no contributions, loans, shares or fines can be deleted. Otherwise deactivate them.
            </template>
            <template v-slot:footer><button @click="destroyMember" class="btn btn-danger">Delete</button></template>
        </ConfirmModal>

        <MemberRolesModal v-if="rolesMember" :group-id="groupId" :member="rolesMember"
            :assignable-roles="assignableRoles" @close="rolesMemberId = null" @changed="$emit('changed')" />
    </div>
</template>

<script>
/**
 * The actions on a member and the windows they open: edit, link to an account, roles, suspend or reinstate, remove from the group
 * and delete. The member list and the member's own page both use it, so the two always behave the same. A parent opens a window
 * through a ref, for example `$refs.actions.openEdit(member)`, and reloads when it emits `changed`.
 */
export default {
    props: {
        groupId: { type: Number, required: true },
        membershipTypes: { type: Array, default: () => [] },
        assignableRoles: { type: Array, default: () => [] },
        // The members as the parent shows them, so that the roles window always has the latest roles of the member.
        members: { type: Array, default: () => [] },
    },

    emits: ["changed", "deleted"],

    data() {
        return {
            errors: {},
            editModal: false,
            editing: { id: null, name: "", phone_number: "", has_account: false, membership_type_id: "" },
            linkModal: false,
            linking: { id: null, name: "" },
            linkLogin: "",
            linkPreview: null,
            linkLooked: false,
            exitModal: false,
            exiting: { id: null, name: "" },
            exitReason: "",
            rolesMemberId: null,
            deleting: null,
        };
    },

    computed: {
        base() {
            return `/groups/${this.groupId}/members`;
        },
        rolesMember() {
            return this.members.find((member) => member.id === this.rolesMemberId) ?? null;
        },
    },

    methods: {
        openEdit(member) {
            this.editing = {
                id: member.id,
                name: member.name,
                phone_number: member.phone,
                has_account: member.has_account,
                membership_type_id: member.membership_type.id,
            };
            this.errors = {};
            this.editModal = true;
        },

        update() {
            axios
                .put(`${this.base}/${this.editing.id}`, {
                    name: this.editing.name,
                    phone_number: this.editing.has_account ? null : this.editing.phone_number,
                    membership_type_id: this.editing.membership_type_id,
                })
                .then((response) => this.done(response.data.message))
                .catch(this.handleError);
        },

        openLink(member) {
            this.linking = { id: member.id, name: member.name };
            this.linkLogin = "";
            this.linkPreview = null;
            this.linkLooked = false;
            this.errors = {};
            this.linkModal = true;
        },

        lookupLink() {
            if (!this.linkLogin.trim()) {
                return;
            }

            this.errors = {};

            axios
                .get(`${this.base}/lookup`, { params: { q: this.linkLogin, except: this.linking.id } })
                .then((response) => {
                    this.linkPreview = response.data.data;
                    this.linkLooked = true;
                })
                .catch(this.handleError);
        },

        link() {
            axios
                .patch(`${this.base}/${this.linking.id}/link`, { login: this.linkLogin })
                .then((response) => this.done(response.data.message))
                .catch(this.handleError);
        },

        openRoles(member) {
            this.rolesMemberId = member.id;
        },

        setStatus(member, status, reason = null) {
            return axios
                .patch(`${this.base}/${member.id}/status`, { status, reason })
                .then((response) => this.done(response.data.message))
                .catch(this.handleError);
        },

        openExit(member) {
            this.exiting = { id: member.id, name: member.name };
            this.exitReason = "";
            this.errors = {};
            this.exitModal = true;
        },

        confirmExit() {
            this.setStatus(this.exiting, "exited", this.exitReason);
        },

        askDelete(member) {
            this.deleting = member;
        },

        destroyMember() {
            const member = this.deleting;

            this.deleting = null;

            axios
                .delete(`${this.base}/${member.id}`)
                .then((response) => {
                    this.$toast.success(response.data.message);
                    this.$emit("deleted", member);
                })
                .catch((error) => {
                    const data = error.response?.data;

                    this.$toast.error(data?.errors?.member?.[0] ?? data?.error ?? data?.message ?? "Something went wrong. Please try again.");
                });
        },

        done(message) {
            this.closeModals();
            this.$toast.success(message);
            this.$emit("changed");
        },

        closeModals() {
            this.editModal = false;
            this.linkModal = false;
            this.exitModal = false;
            this.errors = {};
        },

        handleError(error) {
            const data = error.response?.data;

            if (error.response?.status === 422 && data?.errors) {
                this.errors = data.errors;

                if (data.errors.status) {
                    this.closeModals();
                    this.$toast.error(data.errors.status[0]);
                }

                return;
            }

            this.$toast.error(data?.error ?? data?.message ?? "Something went wrong. Please try again.");
        },
    },
};
</script>
