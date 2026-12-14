# Test plan: 002 Authentication and login history

Contract v1। Backend test: tests/Feature/AuthTest.php (লিখেছে backend-builder, ৩২টা test মিলিয়ে)। Frontend: manual-test।

| # | criterion | level | layer | test |
|---|---|---|---|---|
| 1 | Login সফল, last_login_at, log | API | backend | test_login_by_email_and_phone_succeeds_and_logs |
| 2 | একই generic বার্তা, সঠিক failure_reason | API | backend | test_failures_share_one_message_and_log_reasons |
| 3 | ৬ষ্ঠ চেষ্টা locked, মেয়াদ শেষে আবার চলে | API | backend | test_sixth_attempt_is_locked_logged_and_recovers |
| 4 | Phone তিন রূপ + বাংলা অঙ্ক | unit/API | backend | test_phone_normalisation_and_login_variants |
| 5 | Logout, back button, event | API + manual | both | test_logout_ends_session_blocks_cache_and_logs_event, manual-test |
| 6 | Timeout redirect/401, ২ মিনিটের warning | API + manual | both | test_expired_session_redirects_page_and_401_for_xhr, test_ping_*; warning JS: manual |
| 7 | Password change | API + manual | both | test_password_change, test_password_change_validation |
| 8 | Language ও density পরের login-এ | API + manual | both | test_preferences_saved_and_applied_on_next_login |
| 9 | Guest redirect ও intended URL | API | backend | test_guest_redirected_and_returns_to_intended_url |
| 10 | login_logs edit/delete নেই | unit | backend | test_login_logs_cannot_be_edited_or_deleted |
| 11 | app:create-admin | command | backend | test_create_admin_command_and_force |
| 12 | Password log-এ যায় না | API | backend | test_passwords_are_never_stored_in_logs_or_audit |

## Not tested
- ১২০ মিনিট আসল অপেক্ষা (সময় ভ্রমণ/redirect দিয়ে প্রমাণ)।
- ২ মিনিট আগের warning popup-এর সময় (Alpine; দেখা গেছে শুরুতে লুকানো, সময় যাচাই বাকি)।
