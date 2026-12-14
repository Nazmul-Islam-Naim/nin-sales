# Test plan: 003 Dynamic roles and permissions

Contract v1। Backend test: tests/Feature/RolesTest.php (১৯টা, backend-builder)। UI: manual-test।

| # | criterion | level | layer | test |
|---|---|---|---|---|
| 1 | Seeder সম্পূর্ণ ও idempotent | API | backend | test_seeding_is_complete_and_idempotent, test_default_matrix |
| 2 | ব্যবহৃত key সব seeded | unit | backend | test_every_used_key_is_seeded |
| 3 | Super Admin সব পারে | unit | backend | test_super_admin_passes_everything_including_future_keys |
| 4 | Sales-এর 403 ও লুকানো menu | API + manual | both | test_role_routes_need_role_manage, manual-test |
| 5 | Delivery-র menu | manual | frontend | manual-test |
| 6 | Permission বদল পরের request-এ | API + manual | both | test_permission_change_applies_next_request, manual-test |
| 7 | দুই role-এর union | unit | backend | test_two_roles_give_union |
| 8 | Delete নিয়ম | API + manual | both | test_delete_rules, manual-test |
| 9 | Admin grid read-only | API + manual | both | test_admin_role_is_read_only, manual-test |
| 10 | Audit একই transaction-এ | unit | backend | test_sync_writes_audit_in_same_transaction, test_sync_rolls_back_when_audit_fails |
| 11 | Forged Livewire action | component | backend | test_forged_livewire_actions_are_rejected (শুধু mount) |
| 12 | Feature test | — | backend | RolesTest |

## Not tested
- Super Admin-কে screen থেকে edit/delete: user পাতা REQ-004-এ আসবে।
- প্রতিটা Livewire action আলাদা করে forged request: শুধু mount ঠেকানো যাচাই।
