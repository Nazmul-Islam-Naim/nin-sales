# Test plan: 004 User management

Contract v2। Backend test: tests/Feature/UsersTest.php (১৪টা)। UI: manual-test।

| # | criterion | level | layer | test |
|---|---|---|---|---|
| 1 | তৈরি, প্রথম login-এ password বদল বাধ্যতামূলক | API + manual | both | test_created_user_logs_in_and_is_forced_to_change_password, manual-test |
| 2 | contact ও duplicate validation | API + manual | both | test_validation_contact_and_duplicates, manual-test |
| 3 | role বদল পরের request-এ | API | backend | test_role_change_applies_next_request |
| 4 | নিষ্ক্রিয় করলে session শেষ, inactive log | API + manual | both | test_deactivate_kills_sessions_logs_inactive_and_reactivate_restores, manual-test |
| 5 | সক্রিয় করলে login ফেরে | API + manual | both | একই test, manual-test |
| 6 | নিজেকে ও শেষ Super Admin আটকানো | unit (service) | backend | test_self_and_last_super_admin_guards_at_service_layer |
| 7 | non-Super-Admin flag বদলাতে পারে না | unit | backend | test_only_super_admin_can_set_or_remove_flag_even_forged |
| 8 | role escalation guard | unit | backend | test_role_escalation_guard_and_assignable_roles |
| 9 | temp password কোথাও leak নয় | API + manual | both | test_temp_password_never_leaks, manual-test |
| 10 | একটা audit, rollback | unit | backend | test_exactly_one_audit_record_per_write, test_audit_failure_rolls_everything_back |
| 11 | user.manage ছাড়া 403 | API | backend | test_routes_are_403_without_user_manage_and_reachable_with_it |
| 12 | feature test | — | backend | UsersTest |

## Not tested
- Edit পাতায় role বদলের UI (service/test-এ যাচাই, browser-এ নয়)।
- Super Admin flag toggle UI।
