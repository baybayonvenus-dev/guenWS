#!/usr/bin/env bash
# Smoke checks against the running XAMPP site. Run from anywhere: bash tests/smoke.sh
cd "$(dirname "$0")/.."
BASE=${BASE:-http://localhost/lagalag}   # with start.bat: BASE=http://localhost:8090 bash tests/smoke.sh
PHP=/c/xampp/php/php.exe
code() { curl -s -o /dev/null -w "%{http_code}" "$1"; }
fail=0; expect() { [ "$2" = "$3" ] && echo "PASS $1" || { echo "FAIL $1 (got $3)"; fail=1; }; }
has() { grep -q "$1" && echo 1 || echo 0; }   # presence check: 1 if stdin contains $1

# Task 1: setup
expect "hero image loads" 200 "$(code $BASE/images/webbr.webp)"
expect "about image path relative" 0 "$(grep -c 'src="/images/' html/about.html)"


# Task 5: public shell + services
expect "services 200" 200 "$(code $BASE/html/services.php)"
expect "services lists seeded unit" 1 "$(curl -s $BASE/html/services.php | has 'Wooden Room 1')"
expect "old services.html gone" 404 "$(code $BASE/html/services.html)"
expect "no links to old pages" 0 "$(grep -rlE '(services|gallery|contact)\.html' index.html html/ includes/ | wc -l | tr -d ' ')"


# Task 6: gallery + contact
expect "gallery 200" 200 "$(code $BASE/html/gallery.php)"
expect "gallery has 18 cards" 18 "$(curl -s $BASE/html/gallery.php | grep -c 'data-category=')"
expect "contact 200" 200 "$(code $BASE/html/contact.php)"
expect "contact rejects missing csrf" 400 "$(curl -s -o /dev/null -w '%{http_code}' -d 'firstname=a' $BASE/html/contact.php)"
J=$(mktemp); tok() { grep -oE 'name="csrf" value="[a-f0-9]{64}"' | grep -oE '[a-f0-9]{64}' | head -1; }
T=$(curl -s -c $J -b $J $BASE/html/contact.php | tok)
BAD=$(curl -s -c $J -b $J --data-urlencode "csrf=$T" -d 'firstname=Pe%C3%B1a+%3Cb%3E' --data-urlencode 'lastname=X' --data-urlencode 'email=bad' --data-urlencode 'message=Hello there' $BASE/html/contact.php)
expect "contact shows email error" 1 "$(echo "$BAD" | has 'Enter a valid email address.')"
expect "contact escapes old input" 1 "$(echo "$BAD" | has 'Peña &lt;b&gt;')"
expect "contact keeps no raw tag" 0 "$(echo "$BAD" | has 'value="Peña <b>"')"
rm -f $J


# Booking needs a verified account: make one smoke account (idempotent) and sign a cookie jar in.
$PHP tests/smoke_account.php
smoke_login() { local t; t=$(curl -s -c $1 -b $1 $BASE/html/login.php | tok); curl -s -c $1 -b $1 -o /dev/null --data-urlencode "csrf=$t" --data-urlencode "email=smoke@example.com" --data-urlencode "password=smoke-pass-123" $BASE/html/login.php; }

# Task 7: booking flow + status page
J=$(mktemp)
smoke_login $J
T=$(curl -s -c $J -b $J "$BASE/html/book.php?unit=1" | tok)
curl -s -c $J -b $J -o /dev/null -d "csrf=$T&action=choose&unit_id=1&start_date=2027-01-10&end_date=2027-01-12&adults=2&kids=0" $BASE/html/book.php
curl -s -c $J -b $J -o /dev/null -d "csrf=$T&action=details&guest_name=Smoke+Test&email=smoke@example.com&phone=09123456789&notes=" $BASE/html/book.php
SIG=$(curl -s -c $J -b $J "$BASE/html/book.php?step=3" | grep -oE 'name="draft_sig" value="[a-f0-9]{64}"' | grep -oE '[a-f0-9]{64}')
LOC=$(curl -s -c $J -b $J -o /dev/null -w '%{redirect_url}' -d "csrf=$T&action=submit&draft_sig=$SIG" $BASE/html/book.php)
expect "submit redirects to status" 1 "$(echo "$LOC" | grep -c 'status.php?token=')"
expect "status shows pending" 1 "$(curl -s "$LOC" | has 'Pending')"
AGAIN=$(curl -s -c $J -b $J -o /dev/null -w '%{redirect_url}' -d "csrf=$T&action=submit" $BASE/html/book.php)
expect "resubmit goes to step 1" 1 "$(echo "$AGAIN" | grep -c 'step=1')"
COUNT=$($PHP -r "require 'includes/db.php'; echo db()->query(\"SELECT COUNT(*) FROM reservations WHERE email='smoke@example.com'\")->fetch_row()[0];")
expect "exactly one reservation" 1 "$COUNT"
expect "unknown token 404" 404 "$(code "$BASE/html/status.php?token=$(printf '0%.0s' {1..32})")"
expect "step 2 without draft goes to step 1" 1 "$(curl -s -b $J -o /dev/null -w '%{redirect_url}' "$BASE/html/book.php?step=2" | grep -c 'step=1')"
BADDATE=$(curl -s -c $J -b $J -d "csrf=$T&action=choose&unit_id=1&start_date=2026-13-45&end_date=&adults=1&kids=0" $BASE/html/book.php)
expect "malformed date shows field error" 1 "$(echo "$BADDATE" | has 'Pick a valid date.')"
$PHP -r "require 'includes/db.php'; db()->query(\"DELETE FROM reservations WHERE email='smoke@example.com'\");"
rm -f $J


# Task 8: admin auth
expect "admin redirects to login" 1 "$(curl -s -o /dev/null -w '%{redirect_url}' $BASE/admin/dashboard.php | grep -c 'login.php')"
expect "login page 200" 200 "$(code $BASE/admin/login.php)"
expect "logout via GET does nothing" 1 "$(curl -s -o /dev/null -w '%{redirect_url}' $BASE/admin/logout.php | grep -c 'dashboard.php')"


# Task 9: admin reservations
expect "reservations requires login" 1 "$(curl -s -o /dev/null -w '%{redirect_url}' $BASE/admin/reservations.php | grep -c 'login.php')"
expect "reservation detail requires login" 1 "$(curl -s -o /dev/null -w '%{redirect_url}' "$BASE/admin/reservation.php?id=1" | grep -c 'login.php')"
expect "approve POST without login refused" 1 "$(curl -s -o /dev/null -w '%{redirect_url}' -d 'action=approve&id=1' $BASE/admin/reservation.php | grep -c 'login.php')"


# Task 10: uploads are never executed
printf '<?php echo "pwned";' > uploads/gallery/evil.php
expect "php in uploads blocked" 403 "$(code $BASE/uploads/gallery/evil.php)"
rm -f uploads/gallery/evil.php
cp images/logo-mark.svg uploads/gallery/0123456789abcdef0123456789abcdef.svg
expect "non-image type in uploads blocked" 403 "$(code $BASE/uploads/gallery/0123456789abcdef0123456789abcdef.svg)"
rm -f uploads/gallery/0123456789abcdef0123456789abcdef.svg
expect "accommodations requires login" 1 "$(curl -s -o /dev/null -w '%{redirect_url}' $BASE/admin/accommodations.php | grep -c 'login.php')"


# Task 11: admin gallery + messages
expect "admin gallery requires login" 1 "$(curl -s -o /dev/null -w '%{redirect_url}' $BASE/admin/gallery.php | grep -c 'login.php')"
expect "admin messages requires login" 1 "$(curl -s -o /dev/null -w '%{redirect_url}' $BASE/admin/messages.php | grep -c 'login.php')"


# Task 12: reports
expect "reports requires login" 1 "$(curl -s -o /dev/null -w '%{redirect_url}' $BASE/admin/reports.php | grep -c 'login.php')"
expect "export requires login" 1 "$(curl -s -o /dev/null -w '%{redirect_url}' "$BASE/admin/export.php?from=2026-12-01&to=2026-12-31" | grep -c 'login.php')"


# Final review fixes
expect "invalid month renders without fatal" 0 "$(curl -s "$BASE/html/book.php?unit=1&month=2026-13" | has 'Fatal error')"
J=$(mktemp)
smoke_login $J
T=$(curl -s -c $J -b $J "$BASE/html/book.php?unit=1" | tok)
ARR=$(curl -s -c $J -b $J -d "csrf=$T&action=choose&unit_id=1&start_date[]=2026-12-10&end_date=2026-12-12&adults=1&kids=0" $BASE/html/book.php)
expect "array date shows field error" 1 "$(echo "$ARR" | has 'Pick a valid date.')"
expect "array date has no PHP warning" 0 "$(echo "$ARR" | has 'Warning')"
# Stale review: tab A reviews room 1, tab B (same session) switches to room 2, tab A submits.
curl -s -c $J -b $J -o /dev/null -d "csrf=$T&action=choose&unit_id=1&start_date=2027-02-10&end_date=2027-02-12&adults=2&kids=0" $BASE/html/book.php
curl -s -c $J -b $J -o /dev/null -d "csrf=$T&action=details&guest_name=Smoke+Test&email=smoke@example.com&phone=09123456789&notes=" $BASE/html/book.php
SIG=$(curl -s -c $J -b $J "$BASE/html/book.php?step=3" | grep -oE 'name="draft_sig" value="[a-f0-9]{64}"' | grep -oE '[a-f0-9]{64}')
curl -s -c $J -b $J -o /dev/null -d "csrf=$T&action=choose&unit_id=2&start_date=2027-03-10&end_date=2027-03-11&adults=1&kids=0" $BASE/html/book.php
STALE=$(curl -s -c $J -b $J -o /dev/null -w '%{redirect_url}' -d "csrf=$T&action=submit&draft_sig=$SIG" $BASE/html/book.php)
expect "stale review submit sent back to review" 1 "$(echo "$STALE" | grep -c 'step=3')"
COUNT=$($PHP -r "require 'includes/db.php'; echo db()->query(\"SELECT COUNT(*) FROM reservations WHERE email='smoke@example.com'\")->fetch_row()[0];")
expect "stale review inserted nothing" 0 "$COUNT"
$PHP -r "require 'includes/db.php'; db()->query(\"DELETE FROM reservations WHERE email='smoke@example.com'\");"
rm -f $J


# Internal folders are never served (Apache .htaccess and the start.bat router)
expect "tests folder blocked" 403 "$(code $BASE/tests/setup_test.php)"
expect "includes folder blocked" 403 "$(code $BASE/includes/db.php)"
expect "database folder blocked" 403 "$(code $BASE/database/lagalag.sql)"
expect "docs folder blocked" 403 "$(code $BASE/docs/ai-photo-prompts.md)"
expect "dotfiles blocked" 403 "$(code $BASE/.vercelignore)"


# Booker accounts (no email is sent by these checks)
expect "register page 200" 200 "$(code $BASE/html/register.php)"
expect "my bookings needs sign in" 1 "$(curl -s -o /dev/null -w '%{redirect_url}' $BASE/html/my-bookings.php | grep -c 'login.php')"
expect "verify without pending goes to login" 1 "$(curl -s -o /dev/null -w '%{redirect_url}' $BASE/html/verify.php | grep -c 'login.php')"
J=$(mktemp)
T=$(curl -s -c $J -b $J $BASE/html/register.php | tok)
REG=$(curl -s -c $J -b $J -d "csrf=$T&name=A&email=bad&phone=1&password=short&password_confirm=short" $BASE/html/register.php)
expect "register shows field errors" 1 "$(echo "$REG" | has 'Use at least 8 characters for the password.')"
BADLOGIN=$(curl -s -c $J -b $J --data-urlencode "csrf=$T" -d "email=smoke@example.com&password=wrong-pass" $BASE/html/login.php)
expect "wrong password message" 1 "$(echo "$BADLOGIN" | has 'Wrong email or password.')"
NEXT=$(curl -s -o /dev/null -w '%{redirect_url}' "$BASE/html/login.php?next=https://evil.example/x" -c $J -b $J --data-urlencode "csrf=$T" -d "email=smoke@example.com&password=smoke-pass-123")
expect "login ignores outside next" 1 "$(echo "$NEXT" | grep -c 'lagalag.*my-bookings.php\|:8090/html/my-bookings.php')"
expect "my bookings lists smoke booking page" 200 "$(curl -s -o /dev/null -w '%{http_code}' -b $J $BASE/html/my-bookings.php)"
J2=$(mktemp)
T2=$(curl -s -c $J2 -b $J2 "$BASE/html/book.php?unit=1" | tok)
GUESTREDIR=$(curl -s -c $J2 -b $J2 -o /dev/null -w '%{redirect_url}' -d "csrf=$T2&action=choose&unit_id=1&start_date=2027-04-10&end_date=2027-04-12&adults=1&kids=0" $BASE/html/book.php)
expect "signed-out booking goes to sign in" 1 "$(echo "$GUESTREDIR" | grep -c 'login.php?next=book.php')"
rm -f $J $J2
$PHP tests/smoke_account.php cleanup


expect "config folder blocked" 403 "$(code $BASE/config/mail.php)"
expect "storage folder blocked" 403 "$(code $BASE/storage/.htaccess)"


expect "settings requires login" 1 "$(curl -s -o /dev/null -w '%{redirect_url}' $BASE/admin/settings.php | grep -c 'login.php')"

exit $fail
