#!/usr/bin/env bash
# ============================================================
# Full-term regression test — Uaddara SBA
#
# Plays one complete school term (admin setup → subject teachers →
# form teacher → publish → promotion → new year) against a THROWAWAY
# copy of the database, and prints PASS/FAIL for every data-safety rule.
#
# Usage (from the project root, in Git Bash, with XAMPP MySQL running):
#     bash private/tests/term_test.sh
#
# Safe: the real database is only read (mysqldump). All writes go to
# uaddara_sba_test, which is dropped at the end (pass --keep to inspect it).
# ============================================================
set -u
export MSYS_NO_PATHCONV=1

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
command -v cygpath > /dev/null && ROOT="$(cygpath -m "$ROOT")"   # Windows PHP needs C:/… paths
HERE="$ROOT/private/tests"
OUT="$HERE/output"
PHP=${PHP:-/c/xampp/php/php.exe}
MYSQL=${MYSQL:-/c/xampp/mysql/bin/mysql.exe}
MYSQLDUMP=${MYSQLDUMP:-/c/xampp/mysql/bin/mysqldump.exe}
REAL_DB=uaddara_sba
TEST_DB=uaddara_sba_test
PORT=${PORT:-8765}
BASE="http://127.0.0.1:$PORT"
PASSWORD='Test@1234'
KEEP=0; [ "${1:-}" = "--keep" ] && KEEP=1

mkdir -p "$OUT"; rm -f "$OUT"/*.jar "$OUT"/*.html; : > "$OUT/php_errors.log"
PASS=0; FAIL=0

q()  { "$MYSQL" -uroot -N -B "$TEST_DB" -e "$1"; }
ok() { if [ "$2" = "1" ]; then PASS=$((PASS+1)); echo "  PASS  $1"; else FAIL=$((FAIL+1)); echo "  FAIL  $1${3:+   ($3)}"; fi; }
is() { [ "$2" = "$3" ] && ok "$1" 1 || ok "$1" 0 "expected '$3', got '$2'"; }

# ── HTTP helpers ─────────────────────────────────────────────
declare -A TOK
login() {  # login <user> <email>
  rm -f "$OUT/$1.jar"
  local t; t=$(curl -s -c "$OUT/$1.jar" "$BASE/login" | grep -o 'name="_csrf_token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
  curl -s -L -b "$OUT/$1.jar" -c "$OUT/$1.jar" --data-urlencode "_csrf_token=$t" -d role_type=staff \
       --data-urlencode "email=$2" --data-urlencode "password=$PASSWORD" "$BASE/login" > /dev/null
  TOK[$1]=$(curl -s -b "$OUT/$1.jar" -c "$OUT/$1.jar" "$BASE/profile/password" | grep -o 'name="_csrf_token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
}
get()  { curl -s -b "$OUT/$1.jar" -c "$OUT/$1.jar" "$BASE$2"; }
code() { curl -s -o /dev/null -w '%{http_code}' -b "$OUT/$1.jar" -c "$OUT/$1.jar" "$BASE$2"; }
form() {  # form <user> <path> k=v ...   (follows redirect; page saved to last.html)
  local u=$1 p=$2; shift 2; local a=(); for kv in "$@"; do a+=(--data-urlencode "$kv"); done
  curl -s -L -b "$OUT/$u.jar" -c "$OUT/$u.jar" --data-urlencode "_csrf_token=${TOK[$u]}" "${a[@]}" "$BASE$p" > "$OUT/last.html"
}
ajax() {  # ajax <user> <path> k=v ...   (prints raw response)
  local u=$1 p=$2; shift 2; local a=(); for kv in "$@"; do a+=(--data-urlencode "$kv"); done
  curl -s -b "$OUT/$u.jar" -c "$OUT/$u.jar" -H 'X-Requested-With: XMLHttpRequest' --data-urlencode "_csrf_token=${TOK[$u]}" "${a[@]}" "$BASE$p"
}
flashed() { grep -q "alert alert-$1" "$OUT/last.html" && echo 1 || echo 0; }
succeeded() { case "$1" in *'"success":true'*) echo 1;; *) echo 0;; esac; }
student_login() {  # student_login <jar> <student_id_number>
  rm -f "$OUT/$1.jar"
  local t; t=$(curl -s -c "$OUT/$1.jar" "$BASE/login" | grep -o 'name="_csrf_token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
  curl -s -L -b "$OUT/$1.jar" -c "$OUT/$1.jar" --data-urlencode "_csrf_token=$t" -d role_type=student -d "student_id=$2" -d pin=1234 "$BASE/login" > /dev/null
}

# ── 1. Fresh copy of the database ───────────────────────────
echo "Preparing $TEST_DB from $REAL_DB (read-only dump)…"
"$MYSQL" -uroot -e "DROP DATABASE IF EXISTS $TEST_DB; CREATE DATABASE $TEST_DB CHARACTER SET utf8mb4;" || exit 1
"$MYSQLDUMP" -uroot "$REAL_DB" | "$MYSQL" -uroot "$TEST_DB" || exit 1
for m in "$ROOT"/private/database/create_assessments.sql "$ROOT"/private/database/fix_data_integrity.sql "$ROOT"/private/database/sms_delivery_tracking.sql; do
  [ -f "$m" ] && { "$MYSQL" -uroot "$TEST_DB" < "$m" || echo "  (migration $(basename "$m") reported errors)"; }
done

# Test accounts (only in the copy)
HASH=$("$PHP" -r "echo password_hash('$PASSWORD', PASSWORD_BCRYPT);")
ADMIN_EMAIL=$(q "SELECT email FROM users WHERE role='admin' AND is_active=1 ORDER BY id LIMIT 1")
read -r T1 T2 T3 <<< "$(q "SELECT GROUP_CONCAT(id SEPARATOR ' ') FROM (SELECT id FROM users WHERE role='teacher' AND is_active=1 AND email IS NOT NULL ORDER BY id LIMIT 3) t")"
q "UPDATE users SET password_hash='$HASH' WHERE email='$ADMIN_EMAIL' OR id IN ($T1,$T2,$T3); DELETE FROM login_attempts;"
E1=$(q "SELECT email FROM users WHERE id=$T1"); E2=$(q "SELECT email FROM users WHERE id=$T2"); E3=$(q "SELECT email FROM users WHERE id=$T3")

# ── 2. Test server (refuses to run against anything but the copy) ──
if curl -s -m 2 -o /dev/null "$BASE/"; then
  echo "ABORT: port $PORT is already in use by another program. Re-run with PORT=<free port>."; exit 1
fi
# Telegram: a local fake API (nothing reaches the real Telegram) and a throwaway data folder
TG_PORT=${TG_PORT:-8768}
export SBA_TELEGRAM_API="http://127.0.0.1:$TG_PORT" SBA_DATA_DIR="$OUT/data" SBA_TEST_DB="$TEST_DB"
rm -rf "$OUT/data"; : > "$OUT/telegram_calls.jsonl"
"$PHP" -S 127.0.0.1:$TG_PORT "$HERE/fake_telegram.php" > "$OUT/telegram_server.log" 2>&1 &
TGSERVER=$!
"$PHP" -S 127.0.0.1:$PORT -t "$ROOT" "$HERE/router.php" > "$OUT/server.log" 2>&1 &
SERVER=$!
trap 'kill $SERVER $TGSERVER 2>/dev/null; [ $KEEP = 0 ] && "$MYSQL" -uroot -e "DROP DATABASE IF EXISTS '"$TEST_DB"'"' EXIT
for _ in $(seq 40); do curl -s "$BASE/__whichdb" > /dev/null && break; sleep 0.25; done
[ "$(curl -s "$BASE/__whichdb")" = "$TEST_DB" ] || { echo "ABORT: test server is not using $TEST_DB"; exit 1; }

login admin "$ADMIN_EMAIL"; login subj "$E1"; login subj2 "$E2"; login form "$E3"

# ── Telegram helpers (fake API: every call is a line in telegram_calls.jsonl) ──
tgcount() { grep -c "\"method\":\"$1\"" "$OUT/telegram_calls.jsonl"; }
tgsent()  { grep '"method":"sendMessage"' "$OUT/telegram_calls.jsonl" | grep "\"chat_id\":$1[,}]" | grep -c -- "$2"; }
tgjson()  { "$PHP" -r '$d = json_decode((string)@file_get_contents($argv[1]), true) ?: []; foreach (explode(".", $argv[2]) as $k) { $d = is_array($d) ? ($d[$k] ?? "") : ""; } echo is_array($d) ? implode(",", array_keys($d)) : $d;' "$OUT/data/$1" "$2"; }
hook() {  # hook <chat_id> <text> [secret]   → HTTP status of Telegram's call to our webhook
  local s=${3:-$(tgjson telegram.json secret)}
  curl -s -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' -H "X-Telegram-Bot-Api-Secret-Token: $s" \
       --data "{\"update_id\":1,\"message\":{\"message_id\":1,\"chat\":{\"id\":$1,\"type\":\"private\",\"first_name\":\"Head\"},\"text\":\"$2\"}}" \
       "$BASE/telegram/webhook"
}

echo; echo "TELEGRAM — connect the bot and link a phone (fake Telegram API, nothing is really sent)"
form admin /admin/telegram _action=connect token=not-a-token
is "A token in the wrong format is refused" "$(flashed danger)$(tgjson telegram.json bot_username)" "1"
form admin /admin/telegram _action=connect token=123456789:WRONGTOKEN_abcdefghijklmnopqrstuvwxyz
is "A token Telegram rejects is refused" "$(flashed danger)$(tgjson telegram.json bot_username)" "1"
form admin /admin/telegram _action=connect token=123456789:TESTTOKEN_abcdefghijklmnopqrstuvwxyz
is "The right token connects the bot" "$(tgjson telegram.json bot_username)" "test_sba_bot"
is "Telegram is told where to send commands, with a secret" "$(grep '"method":"setWebhook"' "$OUT/telegram_calls.jsonl" | grep -c '/telegram/webhook","secret_token":"[0-9a-f]\{48\}"')" "1"
is "The token is never shown on the page" "$(get admin /admin/telegram | grep -c TESTTOKEN)" "0"
form admin /admin/telegram _action=link_code
CODE=$(grep -o 'start=[0-9]\{6\}' "$OUT/last.html" | head -1 | cut -d= -f2)
is "Admin gets a one-time link code" "${#CODE}" "6"
is "A webhook call without Telegram's secret is refused" "$(hook 777 "/start $CODE" wrong-secret)" "403"
is "…and links nothing" "$(tgjson telegram.json chats)" ""
hook 555 "/start $CODE" > /dev/null
is "The phone that sends the code is linked" "$(tgjson telegram.json chats)" "555"
is "…and is told so" "$(tgsent 555 'Linked')" "1"
hook 888 "/start $CODE" > /dev/null
is "A used code cannot link a second chat" "$(tgjson telegram.json chats)" "555"
hook 888 "/status" > /dev/null
is "An unlinked chat gets no system information" "$(tgsent 888 'Live version')" "0"

JHS=$(q "SELECT id FROM school_levels WHERE code='JHS'")
subj() { q "SELECT id FROM subjects WHERE level_id=$JHS AND subject_name='$1' LIMIT 1"; }
S_ENG=$(subj 'English Language'); S_MATH=$(subj 'Mathematics'); S_SCI=$(subj 'Integrated Science'); S_SOC=$(subj 'Social Studies')
S_EL1=$(q "SELECT id FROM subjects WHERE level_id=$JHS AND subject_name NOT IN ('English Language','Mathematics','Integrated Science','Social Studies') ORDER BY sort_order LIMIT 1")
S_LOWER=$(q "SELECT id FROM subjects WHERE level_id<>$JHS AND subject_name='English Language' LIMIT 1")

# ════════════════════════════════════════════════════════════
echo; echo "ADMIN — set up the term"
form admin /admin/years _action=year_store year_name=2098/2099
Y1=$(q "SELECT id FROM academic_years WHERE year_name='2098/2099'")
form admin /admin/years _action=term_store academic_year_id=$Y1 term_number=1 name="Term 1" total_school_days=60 start_date=2098-09-08 end_date=2098-12-18 next_term_begins=2099-01-06
TM=$(q "SELECT id FROM terms WHERE academic_year_id=$Y1")
form admin /admin/years _action=term_activate term_id=$TM

form admin /admin/years _action=term_store academic_year_id=$Y1 term_number=1 name="Term 1" total_school_days=60 start_date= end_date= next_term_begins=
ok "Duplicate term shows an error, not a blank page" "$(flashed danger)"

form admin /admin/classes _action=class_store class_name="BASIC 8" section=A level_id=$JHS academic_year_id=$Y1 grading_system=proficiency
form admin /admin/classes _action=class_store class_name="BASIC 8" section=B level_id=$JHS academic_year_id=$Y1 grading_system=proficiency
form admin /admin/classes _action=class_store class_name="BASIC 9" section=A level_id=$JHS academic_year_id=$Y1 grading_system=waec "teacher_ids[]=$T3"
C8A=$(q "SELECT id FROM classes WHERE academic_year_id=$Y1 AND class_name='BASIC 8' AND section='A'")
C8B=$(q "SELECT id FROM classes WHERE academic_year_id=$Y1 AND class_name='BASIC 8' AND section='B'")
C9A=$(q "SELECT id FROM classes WHERE academic_year_id=$Y1 AND class_name='BASIC 9' AND section='A'")
OTHER_YEAR_CLASS=$(q "SELECT id FROM classes WHERE academic_year_id<>$Y1 ORDER BY id LIMIT 1")

reg() { form admin /admin/students _action=student_store full_name="$1" surname="$2" gender="$3" date_of_birth=2011-01-01 current_class_id=$4 academic_year_id=$Y1; }
for n in Kofi Ama Yaw Abena Kwabena; do reg "$n Test9" Test9 Male $C9A; done
for n in Esi Kojo; do reg "$n Test8A" Test8A Female $C8A; done
for n in Akua Fiifi; do reg "$n Test8B" Test8B Male $C8B; done
reg "Wrong Year" Wrongyear Female $OTHER_YEAR_CLASS
CLASS_YEAR=$(q "SELECT academic_year_id FROM classes WHERE id=$OTHER_YEAR_CLASS")
STU_YEAR=$(q "SELECT academic_year_id FROM students WHERE surname='Wrongyear' ORDER BY id DESC LIMIT 1")
is "Student's year always matches the class's year" "$STU_YEAR" "$CLASS_YEAR"
form admin /admin/students _action=student_store full_name="No Gender" surname=Nogender gender= date_of_birth= current_class_id=$C9A academic_year_id=$Y1
is "Blank gender is stored as empty (NULL), not ''" "$(q "SELECT IFNULL(gender,'NULL') FROM students WHERE surname='Nogender' ORDER BY id DESC LIMIT 1")" "NULL"
q "UPDATE students SET status='inactive' WHERE surname IN ('Nogender','Wrongyear')"   # keep later counts simple

read -r K AM Y AB KW <<< "$(q "SELECT GROUP_CONCAT(id ORDER BY id SEPARATOR ' ') FROM students WHERE surname='Test9'")"
read -r E8 KJ <<< "$(q "SELECT GROUP_CONCAT(id ORDER BY id SEPARATOR ' ') FROM students WHERE surname='Test8A'")"
read -r AK FI <<< "$(q "SELECT GROUP_CONCAT(id ORDER BY id SEPARATOR ' ') FROM students WHERE surname='Test8B'")"

form admin /admin/teachers _action=assign_subject teacher_id=$T1 "class_ids[]=$C9A" "class_ids[]=$C8A" "class_ids[]=$C8B" "subject_ids[]=$S_ENG" "subject_ids[]=$S_MATH"
form admin /admin/teachers _action=assign_subject teacher_id=$T2 "class_ids[]=$C9A" "subject_ids[]=$S_SCI" "subject_ids[]=$S_SOC" "subject_ids[]=$S_EL1"
form admin /admin/teachers _action=assign_subject teacher_id=$T2 "class_ids[]=$C9A" "subject_ids[]=$S_LOWER"
is "A class cannot get two subjects with the same name" "$(q "SELECT COUNT(*) FROM class_subjects WHERE class_id=$C9A AND subject_id=$S_LOWER")" "0"

cs() { q "SELECT id FROM class_subjects WHERE class_id=$1 AND subject_id=$2 AND term_id=$TM"; }
ENG9=$(cs $C9A $S_ENG); MATH9=$(cs $C9A $S_MATH); SCI9=$(cs $C9A $S_SCI); SOC9=$(cs $C9A $S_SOC); EL9=$(cs $C9A $S_EL1)
ENG8A=$(cs $C8A $S_ENG); ENG8B=$(cs $C8B $S_ENG)

# ════════════════════════════════════════════════════════════
echo; echo "SUBJECT TEACHERS — term scores"
put() { ajax $1 /teacher/scores student_id=$2 class_subject_id=$3 term_id=$TM field=$4 value="$5"; }
i=0
for st in $K $AM $Y $AB $KW; do i=$((i+1))
  for c in $ENG9 $MATH9; do for f in class_test group_work project individual_test; do put subj $st $c $f $(( (i*3+c) % 6 + 9 )) >/dev/null; done; put subj $st $c raw_score $(( (i*17+c) % 50 + 45 )) >/dev/null; done
  for c in $SCI9 $SOC9 $EL9; do for f in class_test group_work project individual_test; do put subj2 $st $c $f $(( (i*5+c) % 7 + 8 )) >/dev/null; done; put subj2 $st $c raw_score $(( (i*13+c) % 55 + 35 )) >/dev/null; done
done
for st in $E8 $KJ; do put subj $st $ENG8A class_test 12 >/dev/null; put subj $st $ENG8A raw_score 70 >/dev/null; done
for st in $AK $FI; do put subj $st $ENG8B class_test 11 >/dev/null; put subj $st $ENG8B raw_score 65 >/dev/null; done

BEFORE=$(q "SELECT raw_score FROM exam_scores WHERE student_id=$K AND class_subject_id=$ENG9")
is "Typing 'abc' as a score is rejected" "$(succeeded "$(put subj $K $ENG9 raw_score abc)")" "0"
is "…and the existing score is unchanged" "$(q "SELECT raw_score FROM exam_scores WHERE student_id=$K AND class_subject_id=$ENG9")" "$BEFORE"
is "Out-of-range component (16/15) is rejected" "$(succeeded "$(put subj $K $ENG9 class_test 16)")" "0"
ajax subj /teacher/scores student_id=$AM class_subject_id=$ENG9 term_id=1 field=raw_score value=77 > /dev/null
is "Score is saved under the subject's own term, not the browser's" "$(q "SELECT COUNT(*) FROM exam_scores WHERE student_id=$AM AND class_subject_id=$ENG9 AND term_id<>$TM")" "0"
is "Score for a student outside the class is rejected" "$(succeeded "$(put subj $E8 $ENG9 raw_score 90)")" "0"
is "Teacher cannot save into another teacher's subject" "$(succeeded "$(put subj2 $K $ENG9 raw_score 90)")" "0"
put subj $Y $ENG9 project 12.5 > /dev/null
get subj "/teacher/scores?id=$ENG9" > "$OUT/grid.html"
is "Decimal score shows as stored (12.5, not 12)" "$(grep -c 'value="12.5"' "$OUT/grid.html")" "1"

echo; echo "SUBJECT TEACHERS — progress bars count only complete students"
# B8 English students have only Class Test (1 of 4 components). The old rule
# (sub_total > 0) showed these cards as 100% SBA done.
# (tr -d '\r': templates checked out on Windows have CRLF line endings)
cards() { get subj /teacher/scores | tr -d '\r' | tr '\n' ' ' | tr -s ' '; }
C=$(cards)
is "One component is not 'done': B8 English shows 0 of 2 complete" "$(grep -o '0 of 2 students have all 4 components · <span class="score-progress-warn">2 partly entered' <<< "$C" | wc -l)" "2"
is "Fully entered B9 subjects show 5 of 5 complete" "$(grep -o '5 of 5 students have all 4 components' <<< "$C" | wc -l)" "2"
for f in group_work project individual_test; do put subj $E8 $ENG8A $f 0 >/dev/null; done
is "A score of 0 counts as entered (1 of 2 complete, 1 partly)" "$(grep -o '1 of 2 students have all 4 components · <span class="score-progress-warn">1 partly entered' <<< "$(cards)" | wc -l)" "1"

echo; echo "SUBJECT TEACHERS — Mock 1"
form admin /admin/assessments _action=assessment_store term_id=$TM assessment_type=mock title="Mock 1" max_score=50
MOCK=$(q "SELECT id FROM assessments WHERE term_id=$TM AND title='Mock 1'")
mk() { ajax $1 /teacher/assessments assessment_id=$MOCK class_subject_id=$3 student_id=$2 value="$4"; }
for st in $K $AM $Y $AB $KW; do for c in $ENG9 $MATH9; do mk subj $st $c 35 >/dev/null; done; for c in $SCI9 $SOC9 $EL9; do mk subj2 $st $c 30 >/dev/null; done; done
is "Mock: 'abc' is rejected" "$(succeeded "$(mk subj $K $ENG9 abc)")" "0"
is "Mock: grade computed (35/50 = 70% → WAEC 2)" "$(q "SELECT grade FROM assessment_scores WHERE assessment_id=$MOCK AND student_id=$K AND class_subject_id=$ENG9")" "2"

# ════════════════════════════════════════════════════════════
echo; echo "FORM TEACHER — attendance, conduct, remarks"
ft() { ajax ${4:-form} "/teacher/class?id=$C9A" student_id=$1 field=$2 value="$3"; }
for st in $K $AM $Y $AB $KW; do ft $st days_present 55 >/dev/null; ft $st conduct_character 4 >/dev/null; ft $st attitude 3 >/dev/null; ft $st teacher_remark "Hardworking and respectful." >/dev/null; done
is "Attendance above term days (75/60) is rejected" "$(succeeded "$(ft $K days_present 75)")" "0"
is "Negative attendance is rejected" "$(succeeded "$(ft $K days_present -3)")" "0"
is "Conduct rating 9 (scale 1-5) is rejected" "$(succeeded "$(ft $K attitude 9)")" "0"
ft $AM conduct_character "" > /dev/null
is "Clearing a rating stores NULL, not 0" "$(q "SELECT IFNULL(conduct_character,'NULL') FROM student_remarks WHERE student_id=$AM AND term_id=$TM")" "NULL"
is "Form teacher cannot edit a child in another class" "$(succeeded "$(ft $E8 teacher_remark 'not my class')")" "0"
R=$(ft 999999 teacher_remark x)
case "$R" in *SQLSTATE*) ok "No raw database error shown to teachers" 0 "$R";; *) ok "No raw database error shown to teachers" 1;; esac
LONG=$(printf 'a%.0s' $(seq 1 301))
is "A remark over 300 characters is rejected" "$(succeeded "$(ft $K teacher_remark "$LONG")")" "0"
get form "/teacher/class?id=$C9A" > "$OUT/class.html"
is "Class teacher page has the quick-remark picker" "$(grep -c 'id="remark-picker"' "$OUT/class.html")" "1"

echo; echo "PUPILS WHO MOVE CLASS, AND SUBJECTS WITH NO TEACHER"
bulkcount() { get admin "/admin/publish/print?class_id=$1&term_id=$TM" | grep -o '[0-9]* Students Formatted' | grep -o '^[0-9]*'; }
is "Bulk Print BASIC 8 A has its 2 pupils" "$(bulkcount $C8A)" "2"
form admin /admin/teachers _action=assign_subject teacher_id=$T1 "class_ids[]=$C8A" "subject_ids[]=$S_SCI"
SCI8A=$(cs $C8A $S_SCI)
put subj $KJ $SCI8A class_test 10 > /dev/null
form admin /admin/teachers _action=remove_subject assignment_id=$SCI8A
is "Removing a teacher from a subject with marks keeps the subject, with no teacher" "$(q "SELECT IFNULL(teacher_id,'none') FROM class_subjects WHERE id=$SCI8A")" "none"
get admin /admin/teachers > "$OUT/teachers.html"
is "Teachers page lists the subject under 'Subjects with no teacher'" "$(grep -c 'id="no-teacher"' "$OUT/teachers.html")" "1"
get admin /teacher/scores > "$OUT/scores_admin.html"
ok "Enter Scores tells the admin a subject has no teacher" "$(grep -q 'No teacher assigned' "$OUT/scores_admin.html" && echo 1 || echo 0)"
form admin /admin/teachers _action=remove_unassigned assignment_id=$SCI8A
is "A subject with no teacher cannot be removed while a pupil in the class has marks for it" "$(flashed danger)$(q "SELECT COUNT(*) FROM class_subjects WHERE id=$SCI8A")" "11"

# Kojo moves from BASIC 8 A to BASIC 8 B mid-term (and back at the end of this section)
EXAM_BEFORE=$(q "SELECT COUNT(*) FROM exam_scores")
q "UPDATE students SET current_class_id=$C8B WHERE id=$KJ"
get admin /admin/system-check > "$OUT/syscheck.html"
ok "System Check spots the result he left behind in BASIC 8 A" "$(grep -q 'BASIC 8 A: 1 pupil' "$OUT/syscheck.html" && echo 1 || echo 0)"
form admin /admin/system-check _action=clear_leftovers
is "'Clear them' removes it" "$(q "SELECT COUNT(*) FROM student_aggregates WHERE student_id=$KJ AND class_id=$C8A AND term_id=$TM")" "0"
is "…and keeps every mark" "$(q "SELECT COUNT(*) FROM exam_scores")" "$EXAM_BEFORE"
is "Bulk Print BASIC 8 A no longer prints a card for him" "$(bulkcount $C8A)" "1"
is "Bulk Print BASIC 8 B now includes him" "$(bulkcount $C8B)" "3"
get admin "/report?student=$KJ&term=$TM" > "$OUT/report_moved.html"
ok "His report card is for BASIC 8 B" "$(grep -q 'BASIC 8 B\|BASIC 8 (B)' "$OUT/report_moved.html" && echo 1 || echo 0)"
ok "…with BASIC 8 B's number on roll" "$(tr -d '\n' < "$OUT/report_moved.html" | grep -q 'No. on Roll:</td>[[:space:]]*<td class="value">3<' && echo 1 || echo 0)"
q "INSERT INTO student_aggregates (student_id, class_id, term_id, aggregate_score, number_of_subjects) VALUES ($KJ, $C8A, $TM, 50, 1)"
is "A leftover result is dropped the next time the class is worked out" "$(bulkcount $C8A)|$(q "SELECT COUNT(*) FROM student_aggregates WHERE student_id=$KJ AND class_id=$C8A AND term_id=$TM")" "1|0"
form admin /admin/teachers _action=remove_unassigned assignment_id=$SCI8A
is "Once no pupil in the class has marks for it, the subject can be removed" "$(flashed success)$(q "SELECT COUNT(*) FROM class_subjects WHERE id=$SCI8A")" "10"
is "…with the marks of the pupil who left" "$(q "SELECT COUNT(*) FROM sba_component_scores WHERE class_subject_id=$SCI8A")" "0"
q "UPDATE students SET current_class_id=$C8A WHERE id=$KJ"
is "Back in BASIC 8 A, he is on its Bulk Print again" "$(bulkcount $C8A)" "2"
form admin /admin/teachers _action=assign_subject teacher_id=$T2 "class_ids[]=$C8A" "subject_ids[]=$S_LOWER"
ok "A second subject with the same name is refused, naming the version already there" "$(grep -q 'already has the .* version' "$OUT/last.html" && echo 1 || echo 0)"
get admin /admin/system-check > "$OUT/syscheck.html"
SC_DATA=$(tr -d '\n' < "$OUT/syscheck.html" | grep -o 'id="sc-data".*id="sc-server"')
ok "System Check: no subjects without a teacher, no doubles, no leftovers" "$([ -n "$SC_DATA" ] && ! grep -q 'is-bad' <<< "$SC_DATA" && echo 1 || echo 0)"

echo; echo "ADMIN — headmaster remarks, lock, publish"
get admin "/admin/remarks?class_id=$C9A" > "$OUT/remarks.html"
is "Remarks class list shows each class once (current year only)" "$(grep -c '<option value="'"$C9A"'"' "$OUT/remarks.html")" "1"
DUPES=$(tr '\n' ' ' < "$OUT/remarks.html" | grep -oE '<option value="[0-9]+"[^>]*>[^<]*' | sed -E 's/<option value="[0-9]+"[^>]*>//; s/\s+/ /g' | sort | uniq -d | wc -l)
is "No duplicate class names in the remarks list" "$DUPES" "0"
for st in $K $AM $Y $AB $KW; do ajax admin "/admin/remarks?class_id=$C9A" student_id=$st field=headmaster_remark value="Aim higher." >/dev/null; done
is "Headteacher page has the quick-remark picker" "$(grep -c 'id="remark-picker"' "$OUT/remarks.html")" "1"
hm() { ajax admin "/admin/remarks?class_id=$C9A" student_id=0 field=save_predefined value="$1"; }
is "Headteacher can save a custom quick remark" "$(succeeded "$(hm 'Keep reading every day.')")" "1"
is "…stored as a headteacher remark" "$(q "SELECT COUNT(*) FROM predefined_remarks WHERE category='headmaster' AND content='Keep reading every day.'")" "1"
hm 'Recommended for promotion.' > /dev/null
is "A built-in quick remark is not saved again" "$(q "SELECT COUNT(*) FROM predefined_remarks WHERE content='Recommended for promotion.'")" "0"

# Basic 8 has no headteacher comments: every step must say so instead of printing a made-up one
get admin /admin/publish > "$OUT/publish.html"
ok "Publish page warns when pupils have no headteacher comment" "$(grep -q 'no headteacher comment\|have a headteacher comment' "$OUT/publish.html" && echo 1 || echo 0)"
is "Headteacher Remarks is in the side menu" "$(grep -c 'admin/remarks" class="nav-item' "$OUT/publish.html")" "1"

for c in $C9A $C8A $C8B; do form admin /admin/publish _action=lock_class class_id=$c term_id=$TM; form admin /admin/publish _action=publish_class class_id=$c term_id=$TM send_sms=0; done
is "Publishing works" "$(q "SELECT COUNT(*) FROM report_card_locks WHERE term_id=$TM AND is_published=1")" "3"
ok "Publishing with missing headteacher comments says so" "$(flashed warning)"
get admin "/report?student=$E8&term=$TM" > "$OUT/report_e8.html"
is "Report card with no headteacher comment has no made-up one" "$(grep -c 'Recommended for promotion' "$OUT/report_e8.html")" "0"
get admin "/admin/publish/print?class_id=$C8A&term_id=$TM" > "$OUT/bulk8a.html"
is "Bulk Print warns about cards with no headteacher comment" "$(grep -c 'class="head-gap' "$OUT/bulk8a.html")" "1"
is "…and prints no made-up comment" "$(grep -c 'Recommended for promotion' "$OUT/bulk8a.html")" "0"
is "Locked: teacher cannot change scores" "$(succeeded "$(put subj $K $ENG9 raw_score 99)")" "0"
is "Published: form teacher cannot change remarks" "$(succeeded "$(ft $K teacher_remark 'changed after publish')")" "0"
is "Published: form teacher cannot change attendance" "$(succeeded "$(ft $K days_present 40)")" "0"
is "Published: admin cannot change headmaster remark" "$(succeeded "$(ajax admin "/admin/remarks?class_id=$C9A" student_id=$K field=headmaster_remark value=changed)")" "0"
form admin /admin/publish _action=unlock_class class_id=$C8B term_id=$TM
ok "Unlock shows a confirmation message" "$(flashed info)"
form admin /admin/publish _action=lock_class class_id=$C8B term_id=$TM; form admin /admin/publish _action=publish_class class_id=$C8B term_id=$TM send_sms=0

POS=$(q "SELECT GROUP_CONCAT(IFNULL(aggregate_grade,99) ORDER BY class_position, student_id) FROM student_aggregates WHERE class_id=$C9A AND term_id=$TM")
SORTED=$(echo "$POS" | tr ',' '\n' | sort -n | paste -sd, -)
is "WAEC class: positions follow the aggregate (best aggregate = 1st)" "$POS" "$SORTED"
BLOCKED=$(code subj2 "/report?student=$E8&term=$TM"); case $BLOCKED in 403|404) BLOCKED=blocked;; esac
is "Subject teacher who doesn't teach the class cannot open its reports" "$BLOCKED" "blocked"
is "Subject teacher of the class can open its report" "$(code subj "/report?student=$E8&term=$TM")" "200"

# ════════════════════════════════════════════════════════════
echo; echo "NEXT YEAR — set up its calendar early"
form admin /admin/years _action=year_store year_name=2099/2100 clone_classes=1 clone_source_year_id=$Y1
Y2=$(q "SELECT id FROM academic_years WHERE year_name='2099/2100'")
form admin /admin/years _action=term_store academic_year_id=$Y2 term_number=1 name="Term 1" total_school_days=65 start_date=2099-09-08 end_date=2099-12-18 next_term_begins=2100-01-06
TN=$(q "SELECT id FROM terms WHERE academic_year_id=$Y2")

echo; echo "SESSION TRANSITION — nothing changes until the checks pass"
form admin /admin/transition _action=year_transition source_year_id=$Y1 target_year_id=$Y2 target_term_id=$TN
is "New year is refused while students have no promotion decision" "$(flashed danger)$(q "SELECT is_active FROM terms WHERE id=$TM")" "11"
form admin /admin/transition _action=term_transition source_term_id=$TM target_term_id=0
is "Next term is refused until Term 2 is set up" "$(flashed danger)$(q "SELECT is_active FROM terms WHERE id=$TM")" "11"
form admin /admin/years _action=term_store academic_year_id=$Y1 term_number=2 name="Term 2" total_school_days=60 start_date=2099-01-06 end_date=2099-01-01 return=term
is "A term that ends before it starts is refused" "$(flashed danger)$(q "SELECT COUNT(*) FROM terms WHERE academic_year_id=$Y1")" "11"
form admin /admin/years _action=term_store academic_year_id=$Y1 term_number=2 name="Term 2" total_school_days=60 start_date=2098-12-01 end_date=2099-04-09 return=term
is "A term whose dates overlap another term is refused" "$(flashed danger)$(q "SELECT COUNT(*) FROM terms WHERE academic_year_id=$Y1")" "11"
form admin /admin/years _action=term_store academic_year_id=$Y1 term_number=2 name="Term 2" total_school_days=60 start_date=2099-01-06 end_date=2099-04-09 next_term_begins=2099-04-01 return=term
is "'Next term begins' before the term ends is refused" "$(flashed danger)$(q "SELECT COUNT(*) FROM terms WHERE academic_year_id=$Y1")" "11"
form admin /admin/years _action=term_store academic_year_id=$Y1 term_number=2 name="Term 2" total_school_days=60 start_date=2099-01-06 end_date=2099-04-09 next_term_begins=2099-04-26 return=term
T2=$(q "SELECT id FROM terms WHERE academic_year_id=$Y1 AND term_number=2")
is "Setting up Term 2 from the checklist goes back to the checklist" "$(grep -c 'Term 2 is set up' "$OUT/last.html" | awk '{print ($1>0)?1:0}')" "1"
N_TM=$(q "SELECT COUNT(*) FROM class_subjects WHERE term_id=$TM")
# An old mistake in this term: BASIC 9 A has English twice (the other level's, with no teacher)
q "INSERT INTO class_subjects (class_id, subject_id, teacher_id, term_id) VALUES ($C9A, $S_LOWER, NULL, $TM)"
form admin /admin/transition _action=term_transition source_term_id=$TM target_term_id=$T2
is "Next term: a subject a class has twice is copied once (the one with the teacher)" "$(q "SELECT GROUP_CONCAT(subject_id) FROM class_subjects cs JOIN subjects s ON s.id=cs.subject_id WHERE cs.term_id=$T2 AND cs.class_id=$C9A AND s.subject_name='English Language'")" "$S_ENG"
q "DELETE FROM class_subjects WHERE class_id=$C9A AND subject_id=$S_LOWER AND term_id=$TM"
is "Next term: Term 2 becomes current with every subject teacher copied" "$(q "SELECT is_active FROM terms WHERE id=$T2")$(q "SELECT is_active FROM terms WHERE id=$TM")|$(q "SELECT COUNT(*) FROM class_subjects WHERE term_id=$T2")" "10|$N_TM"
form admin /admin/transition _action=term_transition source_term_id=$TM target_term_id=$T2
is "Sending the same form twice changes nothing" "$(flashed info)|$(q "SELECT COUNT(*) FROM class_subjects WHERE term_id=$T2")" "1|$N_TM"
is "The term change is in the audit log, with who did it" "$(q "SELECT COUNT(*) FROM audit_log WHERE action='term_transition' AND record_id=$T2 AND user_id IS NOT NULL")" "1"
form admin /admin/years _action=term_delete term_id=$T2
is "The current term cannot be deleted" "$(flashed danger)$(q "SELECT COUNT(*) FROM terms WHERE id=$T2")" "11"
form admin /admin/years _action=year_store year_name=2100/2102
is "A year name that isn't two years in a row is refused" "$(flashed danger)$(q "SELECT COUNT(*) FROM academic_years WHERE year_name='2100/2102'")" "10"
form admin /admin/years _action=year_store year_name=2100/2101 add_terms=1
Y3=$(q "SELECT id FROM academic_years WHERE year_name='2100/2101'")
is "A new year can be created with its three terms" "$(q "SELECT GROUP_CONCAT(term_number ORDER BY term_number) FROM terms WHERE academic_year_id=$Y3")" "1,2,3"
form admin /admin/years _action=year_delete year_id=$Y3
is "An empty year is deleted with its empty terms" "$(q "SELECT COUNT(*) FROM terms WHERE academic_year_id=$Y3")$(q "SELECT COUNT(*) FROM academic_years WHERE id=$Y3")" "00"

echo; echo "END OF YEAR — promotion, then the new year"
form admin /admin/promotions _action=auto_promote class_id=$C8A year_id=$Y1 next_year_id=$Y2 target_class_id="auto:BASIC 9" threshold=0
form admin /admin/promotions _action=auto_promote class_id=$C8B year_id=$Y1 next_year_id=$Y2 target_class_id="auto:BASIC 9" threshold=0
form admin /admin/promotions _action=auto_promote class_id=$C9A year_id=$Y1 next_year_id=$Y2 threshold=0
form admin /admin/transition _action=year_transition source_year_id=$Y1 target_year_id=$Y2 target_term_id=$TN
is "New year: its Term 1 is the current term" "$(q "SELECT id FROM terms WHERE is_active=1")|$(q "SELECT id FROM academic_years WHERE is_active=1")" "$TN|$Y2"
is "New year: subject teachers carried into Term 1 from this year (not another year)" "$(q "SELECT COUNT(*) FROM class_subjects WHERE term_id=$TN")" "$N_TM"

N9A=$(q "SELECT id FROM classes WHERE academic_year_id=$Y2 AND class_name='BASIC 9' AND section='A'")
N9B=$(q "SELECT id FROM classes WHERE academic_year_id=$Y2 AND class_name='BASIC 9' AND section='B'")
is "BASIC 8 A children are in BASIC 9 A" "$(q "SELECT COUNT(*) FROM students WHERE id IN ($E8,$KJ) AND current_class_id=$N9A")" "2"
is "BASIC 8 B children are in BASIC 9 B (sections not merged)" "$(q "SELECT COUNT(*) FROM students WHERE id IN ($AK,$FI) AND current_class_id=$N9B")" "2"
is "New year's BASIC 9 A kept WAEC grading" "$(q "SELECT grading_system FROM classes WHERE id=$N9A")" "waec"
is "Graduates are marked 'graduated'" "$(q "SELECT COUNT(*) FROM students WHERE id IN ($K,$AM,$Y,$AB,$KW) AND status='graduated'")" "5"
is "Admin can still open a graduate's final report" "$(code admin "/report?student=$K&term=$TM")" "200"
student_login kid "$(q "SELECT student_id_number FROM students WHERE id=$E8")"
is "Promoted child can still open last term's report" "$(code kid "/report?student=$E8&term=$TM")" "200"
get admin "/report?student=$AK&term=$TM" > "$OUT/oldreport.html"
is "Old report shows the class the child was in that term" "$(grep -c 'BASIC 8' "$OUT/oldreport.html" | awk '{print ($1>0)?1:0}')" "1"
get subj "/teacher/assessments?term=$TM" > "$OUT/oldmocks.html"
is "Teacher can still view last term's mocks" "$(grep -c 'Mock 1' "$OUT/oldmocks.html" | awk '{print ($1>0)?1:0}')" "1"

echo; echo "SMS DELIVERY TRACKING (fake log rows only — no SMS is sent)"
q "INSERT INTO sms_logs (recipient_phone, message, sms_type, status) VALUES ('0200000001','old row','broadcast','sent');
   INSERT INTO sms_logs (recipient_phone, message, sms_type, status, status_code) VALUES ('0200000002','rejected row','broadcast','rejected',2128);
   INSERT INTO sms_logs (recipient_phone, message, sms_type, status, batch_id) VALUES ('0200000003','waiting row','broadcast','pending','test-not-a-real-batch');"
SMSID=$(q "SELECT id FROM sms_logs WHERE batch_id='test-not-a-real-batch'")
get admin /admin/sms > "$OUT/sms.html"
is "SMS history says why a message was rejected" "$(grep -c 'Sender ID is not registered' "$OUT/sms.html" | awk '{print ($1>0)?1:0}')" "1"
is "Old untracked SMS are not shown as delivered" "$(grep -c 'NOT TRACKED' "$OUT/sms.html" | awk '{print ($1>0)?1:0}')" "1"
form admin /admin/sms _action=check_delivery
is "Check delivery runs and reports back" "$(grep -c 'Checked [0-9]* message' "$OUT/last.html" | awk '{print ($1>0)?1:0}')" "1"
is "A checked message is stamped so the next click moves on" "$(q "SELECT status_checked_at IS NOT NULL FROM sms_logs WHERE id=$SMSID")" "1"

echo; echo "DATA EXPORT — every kind, including last year's term after promotion"
xp() {  # xp <file> k=v ...   admin downloads an export into $OUT/<file> (headers in <file>.h)
  local o=$1; shift; local a=(); for kv in "$@"; do a+=(--data-urlencode "$kv"); done
  curl -s -b "$OUT/admin.jar" -c "$OUT/admin.jar" -D "$OUT/$o.h" -o "$OUT/$o" \
       --data-urlencode "_csrf_token=${TOK[admin]}" -d _action=generate_export "${a[@]}" "$BASE/admin/export"
}
sheet() { "$PHP" -r '$z = new ZipArchive; if ($z->open($argv[1]) !== true) exit("not a zip"); echo $z->getFromName("xl/worksheets/sheet1.xml");' "$OUT/$1"; }
xp res8a.csv export_type=results export_format=csv term_id=$TM class_id=$C8A download_token=testtoken42 \
   "columns[]=class_name" "columns[]=subject_scores" "columns[]=report_status"
is "Last year's results list children in the class they were in then" "$(grep -c '"BASIC 8 A"' "$OUT/res8a.csv")" "2"
is "…with a column per subject and the report status" "$(head -1 "$OUT/res8a.csv" | grep -c 'English Language')$(grep -c ',Published' "$OUT/res8a.csv")" "12"
is "The page is told the download started (stops its spinner)" "$(grep -c 'export_done=testtoken42' "$OUT/res8a.csv.h")" "1"
xp res9a.xlsx export_type=results export_format=excel term_id=$TM class_id=$C9A "columns[]=class_position" "columns[]=aggregate_grade"
is "Excel download is a real .xlsx workbook" "$(grep -ci '^content-type: application/vnd.openxmlformats' "$OUT/res9a.xlsx.h")" "1"
is "Graduates still appear in their final term's results" "$(sheet res9a.xlsx | grep -o 'Test9' | wc -l)" "5"
xp wrong.csv export_type=results export_format=csv term_id=$TM class_id=$N9A
is "A class from another year is refused with a message, not an empty file" "$(grep -ci '^location' "$OUT/wrong.csv.h")$(get admin /admin/export | grep -c 'is not a class in')" "11"
xp att9a.csv export_type=attendance export_format=csv term_id=$TM class_id=$C9A "columns[]=days_present" "columns[]=days_absent"
is "Last year's attendance: graduates' 55 of 60 days, 5 absent" "$(grep -c ',55,5$' "$OUT/att9a.csv")" "5"
xp none.csv export_type=results export_format=csv term_id=$TN class_id=all
is "Nothing recorded yet: a message instead of an empty file" "$(get admin /admin/export | grep -c 'No results recorded')" "1"
xp staff.csv export_type=staff export_format=csv status=active "columns[]=email" "columns[]=password_hash" "columns[]=student_id_number"
is "Teachers export has teacher columns only (unknown ones ignored)" "$(head -1 "$OUT/staff.csv" | sed 's/^\xEF\xBB\xBF//' | tr -d '\r')" '"Full Name",Email'
xp stu.csv export_type=students export_format=csv class_id=$N9B status=active "columns[]=class_name"
is "Students export keeps the section (BASIC 9 B, not BASIC 9)" "$(grep -c '"BASIC 9 B"' "$OUT/stu.csv")" "2"
q "INSERT INTO sms_logs (recipient_phone, message, sms_type, status) VALUES ('0200000004','Welcome! Password: SecretPass99 Please change it.','broadcast','sent')"
xp sms.csv export_type=sms export_format=csv "columns[]=recipient_phone" "columns[]=message"
is "SMS export keeps the phone's 0 and hides passwords" "$(grep -c '0200000004' "$OUT/sms.csv")$(grep -c 'SecretPass99' "$OUT/sms.csv")" "10"
is "Teacher score sheet downloads as .xlsx" "$(curl -s -o /dev/null -w '%{content_type}' -b "$OUT/subj.jar" "$BASE/teacher/export-scores?id=$ENG9&format=excel")" "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
xpre() {  # xpre k=v ...   the page's "Your file" check: what a download would contain, as JSON
  local a=(); for kv in "$@"; do a+=(--data-urlencode "$kv"); done
  curl -s -b "$OUT/admin.jar" --data-urlencode "_csrf_token=${TOK[admin]}" -d _action=preview "${a[@]}" "$BASE/admin/export"
}
is "Your file: counts last year's class and names the file before downloading" \
   "$(xpre export_type=results export_format=csv term_id=$TM class_id=$C8A "columns[]=class_name" | "$PHP" -r '$d = json_decode(stream_get_contents(STDIN), true); echo $d["rows"], "|", str_contains($d["filename"], "Results - BASIC 8 A - "), "|", str_ends_with($d["filename"], ".csv");')" "2|1|1"
is "Your file: says why there is nothing to download (no empty file)" \
   "$(xpre export_type=results term_id=$TN class_id=all | grep -c '"ok":false.*No results recorded')" "1"
PAGE=$(xpre export_type=staff > /dev/null; get admin /admin/export)   # the last download was SMS History
is "Your file: checking does not change the remembered choices" \
   "$(echo "$PAGE" | grep -c 'value="staff" class="xp-radio" checked')$(echo "$PAGE" | grep -c 'value="sms" class="xp-radio" checked')" "01"

echo; echo "TELEGRAM — commands, alerts and digests (fake Telegram API)"
hook 555 "/status" > /dev/null
is "/status answers with System Check" "$(tgsent 555 'Live version')" "1"
hook 555 "/progress" > /dev/null
is "/progress answers with score entry by class" "$(tgsent 555 'Whole school: SBA')" "1"
hook 555 "/errors" > /dev/null
is "/errors answers from the PHP log" "$(tgsent 555 '🧯')" "1"
N0=$(tgcount sendMessage); hook 555 "/all" > /dev/null
is "/all sends status, errors, progress and activity" "$([ $(( $(tgcount sendMessage) - N0 )) -ge 4 ] && echo 1 || echo 0)" "1"

"$PHP" "$HERE/boom.php" "Boom test one" > /dev/null 2>&1
is "A page crash is sent to Telegram with its reference code" "$(tgsent 555 'Reference.*Boom test one')" "1"
"$PHP" "$HERE/boom.php" "Boom test one" > /dev/null 2>&1
is "The same crash again within 15 minutes is grouped, not re-sent" "$(tgsent 555 'Boom test one')" "1"
"$PHP" "$HERE/boom.php" "Boom test two" > /dev/null 2>&1
is "A different crash is sent" "$(tgsent 555 'Boom test two')" "1"

form admin /admin/telegram _action=alerts "alert[errors]=1" "alert[deploys]=1" "alert[activity]=1" daily_time=07:00
is "Alert choices are saved (morning summary switched off)" "$(tgjson telegram.json alerts.daily)" ""
C0=$(wc -l < "$OUT/telegram_calls.jsonl")
"$PHP" "$ROOT/private/cli/telegram.php" cron > "$OUT/cron1.txt" 2>&1
tail -n +$((C0 + 1)) "$OUT/telegram_calls.jsonl" > "$OUT/digest.jsonl"
TNAME=$(q "SELECT full_name FROM users WHERE email='$E1'")
is "Cron sends the activity digest" "$(grep -c 'Activity digest sent to 1' "$OUT/cron1.txt")" "1"
is "…saying who saved what, on which page and class" "$(grep -c "$TNAME" "$OUT/digest.jsonl" | awk '{print ($1>0)?1:0}')$(grep -c 'Score entry — BASIC 9 A · English Language: SBA score' "$OUT/digest.jsonl" | awk '{print ($1>0)?1:0}')" "11"
"$PHP" "$ROOT/private/cli/telegram.php" cron > "$OUT/cron2.txt" 2>&1
is "Nothing new: the next run sends no digest" "$(grep -c 'Activity digest' "$OUT/cron2.txt")" "0"
is "Activity notes never hold passwords or typed text" "$(grep -c -e "$PASSWORD" -e 'Hardworking and respectful' -e 'Aim higher' "$OUT/data/activity.log")" "0"
"$PHP" "$ROOT/private/cli/telegram.php" daily > /dev/null 2>&1
is "The morning summary can be sent" "$(tgsent 555 'Good morning')" "1"
"$PHP" "$ROOT/private/cli/telegram.php" deploy > /dev/null 2>&1
is "A deploy message is sent" "$(tgsent 555 'New version is live')" "1"
hook 555 "/unlink" > /dev/null
is "/unlink stops alerts for that chat" "$(tgjson telegram.json chats)" ""

echo; echo "EVERY PAGE OPENS (admin, subject teacher, form teacher)"
BAD=""
for p in /admin /admin/years /admin/transition "/admin/transition?task=year" /admin/classes /admin/subjects /admin/teachers /admin/students \
         /admin/import /admin/export /admin/publish /admin/settings /admin/sms /admin/promotions /admin/remarks /admin/system-check /admin/telegram \
         /admin/assessments "/admin/publish/print?class_id=$C9A&term_id=$TM" "/assessments/results?assessment=$MOCK&class=$C9A" \
         /teacher /teacher/scores "/teacher/scores?id=$ENG9" /teacher/import /teacher/reports /teacher/assessments \
         "/report?student=$K&term=$TM" /profile/password; do
  c=$(code admin "$p"); case $c in 200|302) ;; *) BAD="$BAD admin:$p=$c";; esac
done
for u in subj form; do
  for p in /teacher /teacher/scores /teacher/import /teacher/reports /teacher/assessments /admin/promotions /profile/password "/teacher/class?id=$N9A"; do
    c=$(code $u "$p"); case $c in 200|302) ;; *) BAD="$BAD $u:$p=$c";; esac
  done
done
is "All pages load without server errors" "${BAD:-none}" "none"

echo; echo "SAFETY NETS"
is "Score and remark changes are recorded in the audit log" "$(q "SELECT COUNT(DISTINCT action) >= 2 FROM audit_log WHERE action IN ('score_update','remark_update','attendance_update')")" "1"
is "Database blocks an impossible rating even if code fails" "$("$MYSQL" -uroot "$TEST_DB" -e "UPDATE student_remarks SET attitude=9 WHERE student_id=$K" 2>&1 | grep -c -i 'constraint')" "1"
LINT=$("$PHP" "$HERE/lint_templates.php")
is "Page helpers are declared before they are used (parent portal crash)" "${LINT:-none}" "none"

echo; echo "PHP errors/warnings during the run:"
ERRS=$(sed 's/^\[[^]]*\] //' "$OUT/php_errors.log" | grep -v "DB_NAME already defined" | grep -E "PHP (Fatal|Warning|Notice|Deprecated)" | sort | uniq -c)
if [ -z "$ERRS" ]; then ok "No PHP errors or warnings" 1; else echo "$ERRS"; ok "No PHP errors or warnings" 0; fi

echo; echo "RESULT: $PASS passed, $FAIL failed"
[ $KEEP = 1 ] && echo "(kept $TEST_DB for inspection)"
[ $FAIL = 0 ]
