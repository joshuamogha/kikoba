---
paths:
  - 'app/Http/Controllers/Api/V1/Manage/**'
---

# Manage

## Leader API shares the website's rules
Leader endpoints (/api/v1/groups/{group}/manage) are guarded by group.can:<GroupPolicy ability>, which merges the path group into group_id and 404s any bound record from another group, so the website's form requests work unchanged. Rules live in actions (Approve*, Manage*, Record*) used by both web and API; actions throw InvalidArgumentException, which the API turns into a 422 under errors.record. Members, roles, share-outs and reports call the web controller via RunsWebActions. Every method must type-hint Group $group, or implicit binding leaves it a string and EnsureIsGroupMember 404s. Route parameter names must match the web ones (member_fine, loan_repayment, ...).
