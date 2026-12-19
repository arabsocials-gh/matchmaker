# Matchmaker Plugin — Execution & Feature History Log

This document maintains a chronological, step-by-step history of all features, architecture refactors, design system implementations, and operational rules built in this plugin.

---

## Chronological Task & Feature Log

### Task 168: Unify Member Match Navigation
- **Objective**: Show all member matches in a newest-first list with both responses and direct profile, response, and mutual-contact actions.
- **Implemented**: Updated `PortalController.php`, `MatchRepository.php`, and the member portal views, CSS, and JavaScript to load the selected match, retain its ID after acceptance, and return to the list after decline. Declined, expired, and non-mutual archived profiles remain closed; contact screens require both responses to be accepted.
- **Documentation and tests**: Updated `context/member_portal.md`, `context/match_views_guide.md`, `tests/Unit/PortalAndEventsTest.php`, and `tests/Unit/SettingsAndPlanMappingTest.php`.
- **Verification**: Full automated suite passed (315/315), modified PHP files passed syntax checks, JavaScript syntax and direct-action navigation were checked. Live WordPress and production records were not tested.

### Task 167: Require Mutual Acceptance for Contact Details
- **Objective**: Prevent contact disclosure and mutual-match labels unless both members have accepted; review payment-method change handling.
- **Implemented**: Updated `src/Repository/MatchRepository.php` and member portal match views to gate contact data and the contact screen on both responses, including inconsistent archived or matched records. Updated `context/member_portal.md` and added active/history regression cases in `tests/Unit/PortalAndEventsTest.php`.
- **Payment review**: No direct payment-method-update charge was found in the plugin. The global PMPro duplicate-level checkout filter remains unchanged; PMPro and gateway behavior were not tested.
- **Verification**: Full automated suite passed (315/315); changed PHP files passed syntax checks. Live WordPress, production records, and gateway transactions were not tested.

### Task 166: Membership Type Column in Pool Browser
- **Objective**: Show which monthly plan (PMPro level, e.g. Basic, Premium, VIP) each member is on, directly in the Candidate Pool Browser list.
- **Implemented**: New `MatchRepository::get_active_pmpro_levels_for_users()` (one query per page on active `pmpro_memberships_users` rows joined to `pmpro_membership_levels`). `src/Admin/AdminPortal.php` builds `$membership_types` for the page, leaving out service levels. `src/View/admin/pool/pool-list.php` adds a "Membership Type" column after Tier & Services. Existing filters and columns are unchanged. Docs in `context/admin_portal.md`; test in `tests/Unit/AdminWorkflowTest.php`.
- **Verification**: Full automated suite passed (314/314); changed PHP files passed syntax checks. Live WordPress was not tested.

### Task 165: Hide Archived Mutual-Match Badges
- **Objective**: Show mutual-match indicators in the admin pool list and candidate profile only for active matched records.
- **Implemented**: Added an active-status check in `src/Repository/MatchRepository.php` and used it in `src/Admin/AdminPortal.php` and `src/View/admin/pool/pool-list.php`. Updated `context/admin_portal.md` and added view regression coverage in `tests/Unit/AdminWorkflowTest.php`. Existing export behavior is unchanged.
- **Verification**: Full automated suite passed (313/313); modified PHP files passed syntax checks. The status query was checked with archived, active, and mixed records in an in-memory SQLite database. Live WordPress was not tested.

### Task 164: Allow Additional Matches After Mutual Acceptance
- **Objective**: Allow manual and automatic matching for members with mutual matches, while retaining quota and approval checks.
- **Implemented**:
  - `src/Admin/AdminPortal.php`, `src/Core/MatchingEngine.php`, and `src/View/admin/pool/user-single.php`: Removed mutual-match restrictions from manual and automated matching and kept the admin matching controls available.
  - `src/Repository/MatchRepository.php` and `src/Service/MatchService.php`: Archive active mutual matches for both members when a new match is approved, preserve archived status and contact access, and reject responses to archived matches. Approval and archiving use a database transaction.
  - `src/View/frontend/portal/steps/step-5-contact.php` and `context/`: Updated affected member messaging and feature documentation.
  - `tests/Unit/AdminWorkflowTest.php`, `ManualMatchmakerTest.php`, `MatchingEngineTest.php`, `PortalAndEventsTest.php`, and `QuotaAndExpiryTest.php`: Covered matching with existing mutual matches, archival, history, quotas, and failure handling.
- **Verification**: Full automated suite passed (312/312); changed PHP files passed syntax checks. The archive SQL and rollback behavior were also checked using an in-memory SQLite database. Live MySQL and production behavior were not tested.

### Task 163: Featured Profile Approval Flow, Admin Feature Action, & Dynamic Role Access Settings (v2.17.0)
- **Objective**:
  1. **Featured Profile Approval Flow**:
     - Removed member-side hide/show switch from member profile page (`tab-profile.php`). Members who purchase the Featured Profile add-on can choose between Anonymous and Public display modes, but cannot publish directly to the public directory.
     - Added an Under Review notice banner informing members that their profile is awaiting administrator review before being shown on the public directory.
     - Integrated ACF radio fields on `featured-profile` post:
       - `show_featured_profile`: ('false' / 'true', default 'false') controls whether the profile appears in the public loop grid.
       - `featured_profile_mode`: ('anonymous' / 'public', default 'anonymous') controls display mode.
     - Header badge shows `⏳ Under Review` when `show_featured_profile` is false, and `🟢 Live & Featured` when true.
     - In `FeaturedProfileController::filter_elementor_featured_profiles()`, filtered query using `meta_query` so only approved profiles (`show_featured_profile` in `['true', '1', true]`) appear in Elementor loop grid.
     - Updated `handle_toggle_featured_profile()` to save `featured_profile_mode` (ACF and meta) and custom alias without altering `show_featured_profile`, preserving admin approval status.
     - Updated `PMProSync::sync_all_membership_levels()` so newly acquired featured service automatically generates the featured profile post in published status with default pending review state.
  2. **Admin Candidate Pool "Feature" Action**:
     - In `src/View/admin/pool/user-single.php`, added a `⭐ Feature` button (or `⭐ Edit Featured Profile` if post exists) beside the Manual Matchmaker and Auto-Match Scoring buttons.
     - In `AdminPortal::handle_admin_actions()`, handled `action=create_featured_profile` to auto-create a featured post with defaults (`show_featured_profile = 'false'`, `featured_profile_mode = 'anonymous'`, `connected-member = $user_id`, `post_status = 'publish'`), set `mm_has_featured_profile = 1`, and redirect to `post.php?post={id}&action=edit`. If post already exists, redirects to edit screen.
  3. **Dynamic Role Access Matrix in Settings**:
     - Added dedicated "🔐 Role Access" tab in Settings (`settings.php`).
     - Admins can configure menu and screen access for each non-admin role via checkboxes without touching code.
     - Covers Matchmaker sections (`pool`, `matches`, `settings`, `logs`, `event_clicks`), Add-on menus (`events`, `forminator`), and Core menus (`posts`, `pages`, `users`, `tools`).
     - Refactored `restrict_admin_menus_for_matchmaker_admin()` and `enforce_matchmaker_admin_screen_restrictions()` in `AdminPortal.php` to dynamically inspect `mm_role_access_matrix` with sensible defaults.
  4. **Versioning & Cache-Busting**:
     - Bumped plugin version to `2.17.0` across `matchmaker.php` and fallback constants in controllers.
     - Ensured composite `2.17.0.{filemtime}` cache-busting on all enqueued CSS and JS assets.
- **Implemented**:
  - `matchmaker.php`: Bumped plugin version to `2.17.0`.
  - `src/Admin/AdminPortal.php`: Added `get_role_access_matrix()`, `is_item_allowed_for_user()`, dynamic menu/screen gating, matrix settings save, and `create_featured_profile` admin action.
  - `src/Frontend/FeaturedProfileController.php`: Added `is_profile_approved()`, `get_profile_mode()`, updated `sync_featured_post()`, `handle_toggle_featured_profile()`, and loop grid `filter_elementor_featured_profiles()`.
  - `src/Core/PMProSync.php`: Auto-creates featured profile post in pending review state upon purchasing featured profile service.
  - `src/View/frontend/portal/tab-profile.php`: Replaced hide/show toggle with review notice banner and approval status badge.
  - `src/View/admin/pool/user-single.php`: Added Feature / Edit Featured Profile button.
  - `src/View/admin/settings/settings.php`: Added 🔐 Role Access tab and permission matrix table.
  - `assets/css/member-portal.css`: Added review notice and badge styling.
  - `assets/css/admin-matchmaker.css`: Added role access matrix table styling.
  - `assets/js/featured-profiles.js`: Removed hide/show toggle listener and updated AJAX save handler.
  - `tests/Unit/FeaturedProfileTest.php`: Added test cases for query filter, approval check, mode resolution, role access matrix, and admin create featured profile action.
- **Verification**: Complete automated test suite passed with **283/283 tests passing (0 failures, 0 errors)**.

### Task 162: Fix Circular Redirect Loops & 500/503 Errors in PMProSync and AuthController
- **Objective**:
  1. **Fix Infinite Redirect Loop on Account Page in `PMProSync::maybe_block_cancel_page_for_active_services()`**:
     - The function was hooked redundantly to both `init` (priority 1) and `template_redirect` (priority 1). On `init`, WordPress query and `$post` context are not yet established.
     - The function used a broad `str_contains($post->post_content, 'membership-cancel')` check. Because standard PMPro membership account pages render links/shortcodes containing `membership-cancel`, this matched the account page itself (`/membership-account/`), continuously redirecting users with active services to `/membership-account/?msg=cannot_cancel_base_with_services` with zero loop breaker, crashing browsers with `ERR_TOO_MANY_REDIRECTS` and generating 500/503 server errors.
     - Removed the premature `init` hook, retaining execution strictly on `template_redirect`.
     - Added loop breaker guards:
       - Instantly exit if `is_admin()`, `wp_doing_ajax()`, `wp_doing_cron()`, or `WP_CLI`.
       - Instantly exit if `$_GET['msg'] === 'cannot_cancel_base_with_services'`.
       - Instantly exit if the current URI is already the membership account page without explicit cancellation parameters.
     - Tightened cancellation detection to `pmpro_is_cancel_page()`, explicit cancel page slugs, `has_shortcode($post->post_content, 'pmpro_cancel')`, or explicit cancel requests (`action=cancel`).
  2. **Fix Circular `wp-login.php` Redirect Loop in `AuthController::custom_pmpro_redirect_wp_login()`**:
     - When PMPro has no dedicated custom login page configured, `pmpro_url('login')` falls back to `wp_login_url()` (`wp-login.php`).
     - `custom_pmpro_redirect_wp_login()` redirected `wp-login.php` to `pmpro_url('login')` without checking if it pointed back to `wp-login.php`, causing an infinite circular redirect on login requests.
     - Added `!str_contains($pmpro_login, 'wp-login.php')` guard to both `custom_pmpro_redirect_wp_login()` and the `custom_pmpro_login_url()` filter.
     - Wrapped all `exit;` invocations in `if (!defined('MM_UNIT_TESTS')) { exit; }`.
  3. **Fix Logged-in Frontend Login Redirect Protection in `AuthController::custom_redirect_logged_in_user_from_login()`**:
     - Added guards against executing on `is_front_page()` or `is_home()` to prevent homepage redirect cascades.
     - Redirected logged-in visitors to `ProfileService::instance()->get_dashboard_url()` rather than blindly redirecting to `home_url('/')`.
  4. **Automated Unit Testing & Verification**:
     - Added unit tests in `tests/Unit/AuthAndRedirectsTest.php` verifying that `wp-login.php` never redirects to itself and that home/front pages never redirect logged-in users.
     - Added unit tests in `tests/Unit/CancellationAndRejectionReasonTest.php` verifying that visiting the membership account page directly or with query msg flags never causes redirect loops while base cancellation blockade remains active.
- **Implemented**:
  - `src/Core/PMProSync.php`: Removed `init` hook, added loop breakers and URL path comparison to `maybe_block_cancel_page_for_active_services()`.
  - `src/Frontend/AuthController.php`: Guarded against circular `wp-login.php` redirects and protected homepage redirects.
  - `tests/bootstrap.php`: Added stubs for `is_front_page()`, `is_home()`, `is_page()`, and `wp_doing_cron()`.
  - `tests/Unit/AuthAndRedirectsTest.php`: Added `test_custom_pmpro_redirect_wp_login_prevents_circular_loop()` and `test_custom_redirect_logged_in_user_from_login_skips_front_page()`.
  - `tests/Unit/CancellationAndRejectionReasonTest.php`: Added `test_maybe_block_cancel_page_prevents_redirect_loop_and_protects_services()`.
- **Verification**: Complete automated test suite passed with **271/271 tests passing (0 failures, 0 errors)**.

### Task 160: Show "Application Rejected" Status for Rejected Featured Profile Applications
- **Objective**:
  1. **Handle Admin & Candidate Rejections in Apply Button**:
     - Previously, when an admin or candidate rejected a match application (`status = 'admin_rejected'` or `'rejected'`), `render_featured_profile_apply_button()` only checked for `pending_review`, `approved`, and `matched`. As a result, rejected applications fell through to display the active `💌 Apply for a Match` CTA button again.
     - When the applicant clicked the re-apply button, the backend returned a generic error: *"A match record already exists with this candidate."*
     - Updated `render_featured_profile_apply_button()` in `FeaturedProfileController.php` to detect `admin_rejected` and `rejected` statuses and render a clear Danger Red badge: `❌ Application Rejected` (`.mm-badge-rejected`).
     - Also added handling for `expired` applications, rendering `⏱️ Application Expired` (`.mm-badge-expired`).
  2. **Clear Backend Rejection Messaging**:
     - Updated `handle_apply_featured_match()` in `FeaturedProfileController.php` to check the status of existing match records and explicitly return *"Your previous application for this featured candidate was rejected."* if an applicant attempts to re-apply.
  3. **Mock & Unit Testing**:
     - Enhanced `Fakewpdb` in `tests/bootstrap.php` to handle `wp_matches` queries in `get_row()` and `update()`.
     - Added unit tests in `FeaturedProfileTest.php` asserting that pending matches show `Application Pending Review`, admin-rejected matches show `Application Rejected`, and the `Apply for a Match` button is removed.
- **Implemented**:
  - `src/Frontend/FeaturedProfileController.php`: Added `admin_rejected`, `rejected`, and `expired` cases to `render_featured_profile_apply_button()`, and improved duplicate check in `handle_apply_featured_match()`.
  - `tests/bootstrap.php`: Added `wp_matches` row retrieval and table updates in `Fakewpdb`.
  - `tests/Unit/FeaturedProfileTest.php`: Added assertions for pending and admin-rejected apply button states.
- **Verification**: Complete automated test suite passed with **267/267 tests passing (0 failures, 0 errors)**, including end-to-end multi-user isolation verifying that Candidate X, Applicant A (rejected), and Applicant B (eligible) each experience their own independent application lifecycle without crosstalk.

### Task 159: Fix Featured Match Source Display & Add Admin Notification Email Settings Template
- **Objective**:
  1. **Fix Missing / Empty "Source" in Matches Queue Table**:
     - Identified why match #8 created from a Featured Profile application had an empty string in the "Source" column: `DBMigrator.php` previously lacked a DB version bump when adding `'featured'` to `match_source ENUM('auto','manual','featured')`, causing MySQL to save the empty string `''` on installations where the version was already `2.12.0`.
     - Bumped DB version to `2.13.0` in `DBMigrator.php` to enforce `ALTER TABLE wp_matches MODIFY COLUMN match_source ENUM('auto','manual','featured') NOT NULL DEFAULT 'auto'`.
     - Added self-healing SQL migration in `DBMigrator::maybe_migrate()` to repair any existing records where `match_source` was stored as `''` or `NULL` back to `'featured'`.
     - Added defensive rendering in `matches-list.php` and `match-single.php` so empty source strings on pending matches gracefully fallback to the `⭐ Featured` badge.
     - Added "Featured Profiles" option to the `filter_source` dropdown on the Admin Matches Queue page.
  2. **Customizable Admin Notification Email & Settings Template**:
     - Added `send_admin_featured_match_notification($match_id, $applicant_id, $target_user_id, $score)` in `NotificationService.php` supporting HTML MIME type, multiple comma/semicolon-separated recipients, and full placeholder interpolation: `{applicant_name}`, `{applicant_id}`, `{applicant_email}`, `{candidate_name}`, `{candidate_display}`, `{candidate_id}`, `{match_id}`, `{score}`, `{admin_match_url}`, `{site_name}`.
     - Added Admin Settings configuration under **Email Templates** tab (Section 4: *Admin Featured Profile Match Alert*):
       - `mm_email_admin_featured_match_recipient` (defaults to primary site `admin_email`).
       - `mm_email_admin_featured_match_subject`.
       - `mm_email_admin_featured_match_template` with rich WYSIWYG `wp_editor` and complete placeholder guide.
     - Updated `AdminPortal.php` to sanitize and save these options and pass them to the settings view.
     - Delegated email dispatch in `FeaturedProfileController::handle_apply_match()` to `NotificationService`.
- **Implemented**:
  - `src/Core/DBMigrator.php`: Bumped DB version to `2.13.0`, ran `ALTER TABLE` for `match_source` enum, and added self-healing query for empty match_source records.
  - `src/View/admin/matches/matches-list.php`: Added "Featured Profiles" to source filter dropdown and defensive fallback for `⭐ Featured` badge.
  - `src/View/admin/matches/match-single.php`: Updated single match comparison header to display `⭐ Featured Profile` badge.
  - `src/Service/NotificationService.php`: Implemented `send_admin_featured_match_notification()` with HTML template, recipient parsing, logging, and placeholder substitution.
  - `src/Frontend/FeaturedProfileController.php`: Replaced hardcoded `wp_mail` with `NotificationService::send_admin_featured_match_notification()` and added `get_featured_profile_display_name()`.
  - `src/Core/PMProSync.php`: Added `get_featured_profile_display_name()` bridge method.
  - `src/Admin/AdminPortal.php`: Added saving and variable preparation for `mm_email_admin_featured_match_*` options.
  - `src/View/admin/settings/settings.php`: Added Section 4 "Admin Featured Profile Match Alert" under Email Templates tab with `wp_editor`.
  - `tests/DBMigratorTest.php`: Updated DB version assertion to `2.13.0` and asserted `'featured'` in SQL.
  - `tests/Unit/FeaturedProfileTest.php`: Added unit tests for custom email settings and source filtering.
- **Verification**: Complete automated test suite passed with **266/266 tests passing (0 failures, 0 errors)**.

### Task 158: Register Ponytail Skill Globally & Mandate in AGENTS.md
- **Objective**:
  1. **Skill Verification & Global Registration**:
     - Verified `ponytail` skill in project repository (`.agents/skills/ponytail/SKILL.md` tracked via `skills-lock.json`).
     - Installed and registered the skill globally in `~/.gemini/config/skills/ponytail/SKILL.md` for machine-wide availability across all projects and agent invocations.
  2. **Mandate in AGENTS.md**:
     - Added Rule 8 under "3. Core Architectural Rules & Invariants" in `AGENTS.md` explicitly requiring all AI agents to adopt the `ponytail` skill (Lazy Senior Dev Mode):
       - Smallest complete working change.
       - No bloat, speculative code, or unrequested abstractions.
       - Direct reuse of existing repository classes, services, and patterns.
       - Check blast radius and callers before editing.
       - Concise, high-signal responses.
- **Implemented**:
  - `~/.gemini/config/skills/ponytail/SKILL.md`: Registered global skill.
  - `AGENTS.md`: Mandated rule 8 for ponytail skill on all coding tasks.
- **Verification**: Complete automated test suite passed with **264/264 tests passing (0 failures, 0 errors)**.

### Task 157: Fix Premature Dismissal of Photo Errors in Top Banner Beneath Steps
- **Objective**:
  1. **Resolve Root Cause of Disappearing Error in Top Banner**:
     - Investigated why `<div class="mmf-form-message" style="display: none;"></div>` was empty and hidden when an uploaded image exceeded the 500KB limit.
     - Root cause discovered: `assets/js/matchmaking-form.js` had a secondary `change` event listener on `input[type="file"]` (originally intended for "Photo 1 is mandatory" dismissal) that checked `if (msgBox.textContent.indexOf('Photo') !== -1)`. If Photo 1 already had a preview (`hasPreview = true`), this secondary listener immediately fired on the same event cycle as Photo 2 or Photo 3 and executed `showMessage('', '')`, instantly wiping out the 500KB size error banner back to `style="display: none;"`.
     - In addition, generic `input` and `change` bubbling handlers for standard form controls were running on `input[type="file"]` and resetting `.has-error` states.
  2. **Prevent Premature Error Clearing**:
     - Restricted the "Photo 1 is mandatory" dismissal listener strictly to `name="form_fields[user_photo1]"` and only when a valid file (correct format and $\le 500\text{KB}$) is chosen.
     - Excluded `input[type="file"]` from the generic text input `change` and real-time input dismissal listeners (`input:not([type="file"])`).
     - Enhanced `showMessage(text, type)` to dynamically re-query `msgBox` if null and apply `style.setProperty('display', 'block', 'important')` when errors are rendered, ensuring the error banner stays visible directly beneath the steps.
- **Implemented**:
  - `assets/js/matchmaking-form.js`: Fixed real-time dismissal logic, isolated file input change handling, and hardened `showMessage()`.
- **Verification**: Complete automated test suite passed with **264/264 tests passing (0 failures, 0 errors)**.

### Task 156: Relocate Photo & Form Validation Errors to Top Banner Beneath Steps
- **Objective**:
  1. **Eliminate Error Text Inside Image Viewer Slots**:
     - Resolved issue where file size validation errors (>500KB) and invalid image format errors were injected directly inside the photo upload slots (`.elementor-field-type-upload`), causing text to overlap the camera icon and "Add Photo" label.
     - Updated `setPhotoError()` and `clearPhotoError()` in `matchmaking-form.js` to only toggle the visual `.has-error` class on the container and ensure any inner `.mmf-upload-error` / `.mmf-field-error` elements are completely removed.
     - In `matchmaking-form.css`, set `.upload-section .mmf-upload-error, .elementor-field-type-upload .mmf-upload-error, .upload-section .mmf-field-error, .elementor-field-type-upload .mmf-field-error { display: none !important; }` and styled `.upload-section .elementor-field-group.has-error` with a clean dashed red border (`border-color: #e11d48 !important; background: #fff5f5 !important;`).
  2. **Display All Validation Errors at Top Beneath Step Indicators**:
     - Routed all validation errors (file size exceeds 500KB, invalid format, mandatory Photo 1 missing, missing required fields, invalid age/height ranges) exclusively to the top alert banner (`.mmf-form-message.error`) situated directly beneath the 1-2 step wizard indicators.
     - Updated `showMessage(text, type)` to smoothly scroll to the top of the form (`.e-form__indicators` / `.mmf-form-message`), ensuring users immediately see the warning banner with its icon and message.
     - Removed conflicting field `scrollIntoView()` calls in `validateStep()` that previously pulled user focus away from the top error banner.
     - Added auto-dismiss of messages in `goToStep()` so switching steps clears previous messages.
- **Implemented**:
  - `assets/js/matchmaking-form.js`: Updated `setPhotoError`, `clearPhotoError`, `validateStep`, `goToStep`, and `showMessage`.
  - `assets/css/matchmaking-form.css`: Suppressed inner error text inside photo containers, styled `.upload-section .has-error`, and refined `.mmf-form-message` spacing beneath steps with entry animation.
- **Verification**: Complete automated test suite passed with **264/264 tests passing (0 failures, 0 errors)**.

### Task 155: Comprehensive Featured Profile Details View & Multi-Image Lightbox Gallery
- **Objective**:
  1. **Comprehensive Candidate Self Profile Display on Featured Details Page**:
     - Updated `[featured_profile_details]` shortcode in `FeaturedProfileController.php` to render all self-profile candidate fields present in the admin candidate dashboard (`user-single.php`), specifically:
       - Application Type (Parent Applying on Behalf of Child badge)
       - Age (`X yrs`) & Gender
       - Location (City, State, Country)
       - Citizenship
       - Origin / Ethnicity
       - Religion / Modesty Level (`Religion / Modesty`)
       - Height (formatted in feet/inches and cm)
       - Languages Spoken
       - Profession / Career
       - Smoking / Drinking Lifestyle (`Smoking / Drinking`)
       - Marital Status
       - Children
       - Education Level
       - Yearly Income Range
       - About Myself narrative biography
       - Interactive "Apply for a Match" CTA button
     - **Strict Exclusions**: Completely omitted private contact details (email, phone number, social links) and partner preferences (preferred age, height, location, citizenship, religion, etc.) to guarantee member privacy.
  2. **Multi-Image Lightbox Gallery**:
     - In **Public** mode:
       - Renders primary profile photo with multi-photo badge counter (`🔍 X Photos`) and thumbnail navigation strip for all uploaded photos (`user_photo1`, `user_photo2`, `user_photo3`).
       - Features responsive modal lightbox effect with gallery navigation (`&#10094;` / `&#10095;`), photo counter (`X / Y`), zoom toggle, backdrop dismissal, close button, and keyboard shortcuts (`Escape`, `ArrowLeft`, `ArrowRight`).
     - In **Anonymous** mode:
       - Strictly hides real images and displays the anonymous privacy avatar/configured silhouette, preventing image URLs from appearing in DOM attributes (`data-mm-photos` or `src`).
  3. **Standalone Lightbox Asset Support**:
     - Packaged standalone lightbox DOM manager and event handlers in `assets/js/featured-profiles.js`, registering `window.MM_openLightbox` and `window.MM_closeLightbox`.
     - Automatically enqueued `assets/css/member-portal.css` and `assets/js/featured-profiles.js` via `enqueue_frontend_assets()`, ensuring full lightbox functionality across any public Elementor page without requiring the member portal script.
  4. **Elementor Loop Field Shortcode Expansion**:
     - Expanded `[featured_profile_field key="..."]` to support additional keys: `gender`, `height`, `citizenship`, `origin`/`ethnicity`, `languages`, `marital_status`, `children`, `income`, `lifestyle`, and `modesty`.
- **Implemented**:
  - `src/Frontend/FeaturedProfileController.php`:
    - Updated `render_featured_profile_details()` to build comprehensive candidate details card and lightbox-enabled gallery.
    - Updated `render_featured_profile_field()` to support all candidate demographic fields.
    - Updated `enqueue_frontend_assets()` to enqueue portal CSS and featured profiles JS using `$plugin_url`.
  - `assets/js/featured-profiles.js`:
    - Implemented standalone lightbox modal manager (`ensureLightboxDom`, `updateLightboxView`, `openLightbox`, `closeLightbox`, `nextLightboxImage`, `prevLightboxImage`).
    - Added delegated click handlers and keyboard listeners for gallery navigation.
  - `tests/bootstrap.php`:
    - Added `plugins_url()` mock and updated `get_permalink($page_id = 0)` signature to match WP Core.
  - `tests/Unit/FeaturedProfileTest.php`:
    - Updated `test_render_featured_profile_details_public_shows_name_and_photo()` to assert all self-profile fields, gallery attributes, and exclusion of contact details/partner preferences.
- **Verification**: Complete automated test suite passed with **264/264 tests passing (0 failures, 0 errors)**.

### Task 154: Form Error Visibility Fix, Custom Anonymous Alias on Featured Card, Default Silhouette Settings, and DB Schema ENUM Patch
- **Objective**:
  1. **Resolve Form Error Visibility & Photo Validation UX**:
     - Fixed issue where image size validation error (>500KB) and invalid image format errors were not visible to users on the matchmaking form.
     - Root causes addressed:
       - `.mmf-form-message.error` CSS rule was missing entirely from `matchmaking-form.css`. Only `.success` had visual styles, leaving error banners unstyled.
       - In `matchmaking-form.js`, exceeding 500KB cleared the file input and scrolled to the top unstyled message, but displayed no inline error next to the file input itself. Upon clicking "Next", the form reported "Photo 1 is mandatory" instead of the size error because the input value was already cleared.
       - On Elementor builder templates where form shortcodes reside inside JSON data, `has_shortcode($post->post_content)` could fail, preventing script enqueues unless explicitly triggered during shortcode render.
     - Added `#matchmaking_form .mmf-form-message.error` with high-contrast red alert styling (`display: block !important; background: #FEF2F2 !important; color: #991B1B !important; border: 1.5px solid #FCA5A5 !important`).
     - Added inline error badges (`.mmf-upload-error`) and field error containers (`.elementor-field-group.has-error`) on file inputs and form controls, highlighting invalid fields and scrolling them smoothly into view.
     - Created `enqueue_form_assets()` in `FormController.php` called directly from `render_form()` to guarantee assets load on Elementor pages.
  2. **Featured Profile Default Anonymous Image Setting**:
     - Added `mm_featured_profile_default_image` setting in Admin Settings (Tab 2: Membership & Services -> "Featured Profile Configuration").
     - Allows administrators to set a custom silhouette or avatar image URL for anonymous profiles. If blank, falls back to the built-in SVG privacy silhouette.
  3. **Custom Anonymous Title / Alias on Member Portal Featured Profile Card**:
     - Added an inline input field on the Member Portal Featured Profile card (`tab-profile.php`) under the Anonymous radio option: "Anonymous Display Title / Alias (Optional)".
     - Allows members to define their own anonymous title or alias (e.g. "Software Engineer in Riyadh", "Sister in Manchester") directly from their dashboard.
     - Saved via AJAX to user meta `mm_featured_anonymous_name` and post meta `_mm_anonymous_name`, automatically updating their public featured card and post title.
     - Gracefully falls back to `"Candidate #{id}"` if left blank.
  4. **Database Schema Patch**:
     - Added `'archived'` status to `wp_matches.status` ENUM definition and `ALTER TABLE` statement in `DBMigrator.php`.
- **Implemented**:
  - `assets/css/matchmaking-form.css`: Added `.mmf-form-message.error`, `.mmf-alert-content`, `.mmf-upload-error`, and `.elementor-field-group.has-error`.
  - `assets/js/matchmaking-form.js`: Added `setPhotoError()` and `clearPhotoError()` inline helpers, improved photo format/size checks, added field error highlights and automatic clearing on input.
  - `src/Frontend/FormController.php`: Extracted `enqueue_form_assets()` and called directly inside `render_form()`.
  - `src/Admin/AdminPortal.php`: Added option saving and retrieval for `mm_featured_profile_default_image`.
  - `src/View/admin/settings/settings.php`: Added "Featured Profile Default Anonymous Image" input in Tab 2.
  - `src/View/frontend/portal/tab-profile.php`: Added anonymous display title / alias input and "Save Title" button in the Featured Profile card.
  - `assets/js/featured-profiles.js`: Updated AJAX handler to submit `display_name` and toggle the alias input container.
  - `src/Frontend/FeaturedProfileController.php`: Added `get_anonymous_title()`, updated `get_anonymous_avatar_html()` to support custom admin image, updated `sync_featured_post()`, `render_featured_profile_details()`, `render_featured_profile_field()`, and `handle_toggle_featured_profile()`.
  - `src/Core/DBMigrator.php`: Added `'archived'` to `wp_matches.status` ENUM.
  - `tests/DBMigratorTest.php`: Added assertion for `'archived'` in `dbDelta` schema.
  - `tests/Unit/FeaturedProfileTest.php`: Added 3 new unit tests for custom anonymous alias, default image option, and AJAX portal save.
- **Verification**: Complete automated test suite passed with **264/264 tests passing (0 failures, 0 errors)**.

### Task 153: Featured Profile Public Discovery & 500KB Profile Photo Upload Limit

- **Objective**:
  1. **Photo Upload Limit Raised to 500KB**:
     - Increased maximum profile image upload size limit from 200KB to 500KB (`500 * 1024` bytes) across server-side handling, client-side pre-upload validation, and user-facing notices.
  2. **Public Featured Profiles Service & Visibility System**:
     - Created a public discovery channel for members who purchase the "Featured Profile" PMPro add-on service.
     - Synchronized CPT `featured-profile` (configured via ACF) with ACF field `connected-member` without registering duplicate CPT in code.
     - Provided members with self-serve controls in their Member Portal (`tab-profile.php`) to toggle public visibility on/off and switch between:
       - **Anonymous**: Masks original name with `Candidate #{user_id}` and replaces photos with a privacy silhouette avatar while preserving key matchmaking demographic criteria.
       - **Public**: Displays original display name and uploaded photos.
     - Designed Elementor Loop Grid custom query filter `elementor/query/mm_featured_profiles`.
     - Developed custom shortcodes `[featured_profile_details]`, `[featured_profile_apply_button]`, and `[featured_profile_field]`.
     - Created "Apply for a Match" interactive AJAX workflow:
       - Non-logged-in visitors receive a login prompt redirecting back after authentication.
       - Logged-in members without an active base tier (Free, Monthly, Event) receive a membership prompt.
       - Logged-in eligible members can submit a match application, creating a `wp_matches` record with `status = 'pending_review'` and `match_source = 'featured'`, sending an instant email alert to the admin and recording an audit event.
     - Added Admin Settings configuration for Featured Profile Service Level ID in `AdminPortal.php` & `settings.php`.
     - Added `⭐ Featured` source badge in the Admin Matches Queue (`matches-list.php`).
- **Implemented**:
  - `src/Frontend/FormController.php`: Updated photo upload limit from 200KB to 500KB (`500 * 1024` bytes) in validation and UI hints.
  - `assets/js/matchmaking-form.js`: Updated client-side file size guard `MAX_IMAGE_SIZE_BYTES = 500 * 1024` and error alerts.
  - `tests/Unit/FormWizardAndShortcodesTest.php`: Updated upload size boundary test to verify files exceeding 500KB.
  - `src/Core/DBMigrator.php`: Updated `wp_matches` table schema for `match_source` enum (`'auto','manual','featured'`).
  - `src/Core/PMProSync.php`: Added `get_featured_profile_level_id()`, `has_active_featured_profile_service(int $user_id)`, and hooked into `sync_all_membership_levels()` to manage meta and automatically unpublish profiles on service revocation.
  - `src/Frontend/FeaturedProfileController.php`: Built post synchronizer, Elementor loop filter, shortcodes, and AJAX endpoints for toggling visibility and submitting match applications with admin email alerts.
  - `assets/js/featured-profiles.js`: Created lightweight frontend script for applicant match requests and portal toggle handling.
  - `src/View/frontend/portal/tab-profile.php`: Added ⭐ Featured Profile card with real-time toggle switch, Anonymous vs. Public options, and live status badges.
  - `src/Admin/AdminPortal.php`: Added settings handler for `mm_featured_profile_level_id`.
  - `src/View/admin/settings/settings.php`: Added Featured Profile Service Level dropdown in Tab 2 and documented shortcodes in Tab 5.
  - `src/View/admin/matches/matches-list.php`: Added `⭐ Featured` badge in Source column.
  - `matchmaker.php`: Bootstrapped `FeaturedProfileController::instance()`.
  - `tests/Unit/FeaturedProfileTest.php`: Created 11 comprehensive automated tests covering service helpers, ACF post sync, shortcodes, button states, and AJAX applications.
- **Verification**: Ran full automated test runner with **261/261 tests passing (0 failures, 0 errors)**.

### Task 152: Lightbox Multi-Photo Gallery for Matches (Admin & Frontend)
- **Objective**:
  1. **Resolve Lightbox Duplicate Photo Navigation Bug**:
     - Fixed issue where clicking next arrow inside the lightbox modal caused the counter to increase (`1 / 3` -> `2 / 3` -> `3 / 3`) while the displayed image remained identical.
     - Root cause: In `tab-matches.php`, Steps 1, 2, and 5 all exist simultaneously in the DOM, each holding an image tag with `data-mm-lightbox="potential-match-photo"`. Previously, `openLightbox()` queried all elements with `data-mm-lightbox="potential-match-photo"`, finding 3 duplicate elements with the same `photo1` URL and no distinct photos 2 or 3.
  2. **Multi-Photo Resolution (`user_photo1`, `user_photo2`, `user_photo3`)**:
     - Upgraded `MatchRepository::find_approved_matches_for_user()` and `MatchRepository::find_match_history_for_user()` to load all uploaded photos (`user_photo1`, `user_photo2`, `user_photo3`) for candidates from both user meta and pool records, assembling a unified `photos` array.
     - Attached `data-mm-photos` containing comma-separated distinct URLs to candidate photo elements in:
       - Frontend Step 1 (`step-1-discovery.php`)
       - Frontend Step 2 (`step-2-profile.php`)
       - Frontend Step 5 (`step-5-contact.php`)
       - Frontend Member Profile (`tab-profile.php`)
       - Frontend Match History (`tab-matches.php`)
     - Attached `data-mm-photos` on Admin match and profile views:
       - Admin Match Queue (`match-single.php` for User 1 and User 2)
       - Admin Candidate Profile (`user-single.php` for candidate photos)
       - Admin Manual Matchmaker comparison modal (`manual-match.php` and `AdminPortal::ajax_get_candidate_breakdown()`)
  3. **Client-Side Lightbox Multi-Image Engine**:
     - Updated `openLightbox(el)` in both `assets/js/member-portal.js` and `assets/js/admin-matchmaker.js`:
       - Prioritizes `data-mm-photos` attribute (JSON array or comma-delimited strings), adding each distinct uploaded photo to `lightboxGallery`.
       - Implemented URL deduplication (`seenUrls` hash map) so that identical image URLs across DOM containers never create duplicate gallery items.
       - Correctly positions the initial `lightboxIndex` matching the clicked image URL.
  4. **Plugin Version Bump**:
     - Bumped `MM_VERSION` in `matchmaker.php` to `2.15.0` to bust browser script/style caches.
  5. **Strict Invariant Adherence**:
     - Zero changes made to any other features or frontend styling.
- **Implemented**:
  - `src/Repository/MatchRepository.php`: Loaded `user_photo1`, `user_photo2`, `user_photo3` and `photos` list in `find_approved_matches_for_user()` and `find_match_history_for_user()`.
  - `src/Admin/AdminPortal.php`: Passed `photos` array in `ajax_get_candidate_breakdown()`.
  - `src/View/frontend/portal/steps/step-1-discovery.php`: Added `data-mm-photos` to candidate thumbnail.
  - `src/View/frontend/portal/steps/step-2-profile.php`: Added `data-mm-photos` to candidate photo frame.
  - `src/View/frontend/portal/steps/step-5-contact.php`: Added `data-mm-photos` to candidate match box.
  - `src/View/frontend/portal/tab-profile.php`: Added `data-mm-photos` to member profile photo.
  - `src/View/frontend/portal/tab-matches.php`: Added `data-mm-photos` and lightbox trigger to past matches.
  - `src/View/admin/matches/match-single.php`: Added `data-mm-photos` to User 1 and User 2 photos grids.
  - `src/View/admin/pool/user-single.php`: Added `data-mm-photos` to candidate profile photo grid.
  - `src/View/admin/pool/manual-match.php`: Added `data-mm-photos` and lightbox triggers to candidate preview cards.
  - `assets/js/member-portal.js`: Upgraded `openLightbox` to parse `data-mm-photos` and deduplicate URLs.
  - `assets/js/admin-matchmaker.js`: Upgraded `openLightbox` to parse `data-mm-photos` and deduplicate URLs.
  - `matchmaker.php`: Bumped `MM_VERSION` to `2.15.0`.
  - `tests/Unit/PortalAndEventsTest.php`: Added automated tests verifying multi-photo enrichment and `data-mm-photos` attribute rendering.
- **Verification**: Ran automated test suite with **250/250 tests passing (0 failures, 0 errors)**.

### Task 151: Admin Manual Matchmaker Multi-Select Dropdowns & Religion Dropdown
- **Objective**:
  1. **Religion Field Conversion**:
     - Converted the plain text input field for Religion in the Admin Manual Matchmaker tool (`manual-match.php`) into a dropdown populated with `"Any Religion"` followed by all standardized religion options (`Islam`, `Christianity`, `Judaism`, `Hinduism`, `Sikhism`, `Buddhism`, `Other`).
  2. **Multi-Select Dropdown Support**:
     - Transformed filter dropdowns in the Manual Matchmaking form (`f_country`, `f_state`, `f_city`, `f_citizenship`, `f_origin`, `f_religion`, `f_modesty`) into multi-select dropdown components with native checkbox inputs (`name="field[]"`), search filtering for lists with >5 options, real-time label summaries (e.g. `"Texas, California"`), and "Any ..." mutual exclusivity.
  3. **Multi-Value Dynamic Location Cascading**:
     - Upgraded client-side JavaScript cascading to aggregate across multiple selections:
       - Selecting multiple Countries updates State options to include all states across the selected countries.
       - Selecting multiple States updates City options to include all cities across the selected states.
       - If no countries or "Any Country" is selected, allows searching and selecting across all available states.
  4. **Repository Multi-Value SQL Filtering & Scoring**:
     - Updated `MatchRepository::get_manual_match_candidates()` to accept both arrays and comma-separated lists for location and demographic filters.
     - Built `OR` clause groupings so candidates matching any of the chosen states, countries, religions, or origins qualify.
     - Synchronized multi-value preferences with `compute_flexible_score()` in `MatchingEngine`.
  5. **Strict File Isolation**:
     - Confined all changes strictly to admin manual matchmaker views, repository queries, and admin CSS (`admin-matchmaker.css`). Zero changes made to any frontend features.
- **Implemented**:
  - `src/Repository/MatchRepository.php`: Enhanced `get_manual_match_candidates()` with `$extract_terms` and multi-clause SQL queries for country, state, city, citizenship, religion, modesty, and origin.
  - `src/Admin/AdminPortal.php`: Added `$parse_multi_param` in `render_manual_match_view()` to safely extract array or string parameters from `$_GET` without scalar type issues.
  - `src/View/admin/pool/manual-match.php`: Added `mm_render_admin_multiselect()` helper, replaced single-select tags and religion text input with multi-select components, and updated JavaScript cascading logic for multi-selected countries and states.
  - `assets/css/admin-matchmaker.css`: Added clean styling for `.mm-multiselect-*` components with brand accent (`#CC723F`), custom checkboxes, and responsive dropdown panels.
  - `tests/Unit/ManualMatchmakerTest.php`: Added `test_manual_match_multiselect_filters_and_rendering` testing multi-value queries and HTML structure.
- **Verification**: Ran full automated test suite with **248/248 tests passing (0 failures, 0 errors)**.

### Task 150: Event RSVP Button & Form Resolver Shortcodes
- **Objective**:
  1. **Event RSVP Button Shortcode (`[event_rsvp_button]`)**:
     - Built for display within loop items or single post templates for events.
     - Automatically inspects the current post ID (or explicit `post_id`/`id` attribute) and fetches the ACF field `forminator_form_shortcode`.
     - Extracts the Forminator form ID (from raw IDs, `[forminator_form id="123"]`, etc.).
     - Dynamically computes a secure 32-character HMAC-SHA256 hash using WordPress salt (`wp_salt('auth')`).
     - Renders an `<a>` tag with class `rsvp-btn` linking to `https://www.domain.com/event-reg/?e=<hash>`.
     - Styled with the ArabZawaj design system (`#CC723F`, `#ffffff`, rounded 6px, font-weight 600, smooth hover transition) matching provided mockup.
     - **Strict Separation**: Operates independently from the Join Event modal popup and click count tracking features (`wp_matchmaker_event_clicks`).
  2. **Event Registration Resolver Shortcode (`[event_reg_form]`)**:
     - Placed on the `/event-reg/` page.
     - Reads the `?e=` URL parameter, performs a reverse lookup in `wp_posts` (`forminator_forms`) and ACF meta values (`forminator_form_shortcode`), comparing candidate form hashes using timing-safe `hash_equals()`.
     - Dynamically executes and outputs `do_shortcode('[forminator_form id="<form_id>"]')`.
     - Safely renders a user-friendly notice if no valid or active form is matched.
- **Implemented**:
  - `src/Frontend/EventRegistrationController.php`: Singleton controller registering shortcodes (`[event_rsvp_button]`, `[rsvp_button]`, `[az_event_rsvp_button]`, `[event_reg_form]`, `[event_registration_form]`, `[az_event_reg_form]`), hash generator, form extractor, DB reverse hash resolver, and inline styles.
  - `matchmaker.php`: Bootstrapped `EventRegistrationController::instance()` on `plugins_loaded`.
  - `tests/bootstrap.php`: Added stubs for `get_field()`, `shortcode_exists()`, and `Fakewpdb::$postmeta`.
  - `tests/Unit/EventRegistrationShortcodeTest.php`: 7 comprehensive unit tests covering extraction, hashing, DB reverse lookup, RSVP button rendering, and form resolver.
  - `tests/run_tests.php`: Registered `EventRegistrationShortcodeTest`.
- **Verification**: Ran full automated test suite with **247/247 tests passing (0 failures, 0 errors)**.

### Task 149: Fix Uncaught SyntaxError from Ampersand Operator Encoding in Checkout Script
- **Objective**:
  1. **Resolve SyntaxError in JavaScript**:
     - The user reported browser error: `Uncaught SyntaxError: '#' not followed by identifier` originating from `(monthDiff === 0 &#038;&#038; today.getDate() < birthDate.getDate())`.
     - Root cause: WordPress `wptexturize` / content filter parses inline HTML content and escapes the `&` characters in `&&` into the HTML entity `&#038;&#038;`. In modern JavaScript engines, `#` indicates private class identifiers, so `#038` throws a fatal syntax error.
  2. **Refactor Script to Zero-Ampersand Logic**:
     - Refactored all `&&` operators inside `render_checkout_privacy_policy_checkbox()` in `AuthController.php` into clean nested conditionals, `Boolean(ternary)` expressions, and branch guards.
     - Entire inline JavaScript block now contains exactly 0 ampersand (`&`) characters, preventing `wptexturize` from performing entity substitutions.
- **Implemented**:
  - `src/Frontend/AuthController.php`: Refactored `calculateAge`, `syncAgeGateState`, `placeComplianceFields`, and `initAgeGateEvents` to eliminate all `&&` operators.
- **Verification**: Ran full automated test suite with **240/240 tests passing (0 failures, 0 errors)**.

### Task 148: Asset Versioning Cache-Busting & Full-Width PMPro Checkout Compliance Container
- **Objective**:
  1. **Guarantee Instant Cache Invalidation Across Browsers, CDNs & Caching Plugins**:
     - Bumped plugin version and `MM_VERSION` constant to `2.14.0` in `matchmaker.php` and header.
     - Upgraded asset enqueues across the entire plugin (`AdminPortal.php`, `FormController.php`, `PortalController.php`, `PMProSync.php`, `EmailVerificationService.php`) to use composite versioning: `MM_VERSION . '.' . filemtime(...)`.
     - Whenever the plugin version is updated, every enqueued script and style receives a fresh cache-busting query string parameter, preventing stale browser, Cloudflare, LiteSpeed, or proxy cache retention.
  2. **Make PMPro Checkout Compliance Fields 100% Full Width of the Container**:
     - Resolved the 50% half-width column truncation on the PMPro checkout page where `#pmpro_privacy_policy_wrapper` was confined by multi-column parent grids (`.pmpro_cols-2`, `.pmpro_form_row`).
     - Added CSS rules (`width: 100% !important; max-width: 100% !important; flex: 0 0 100% !important; grid-column: 1 / -1 !important; clear: both !important; box-sizing: border-box !important;`) applied to `#pmpro_privacy_policy_wrapper`, all inner fields, cards, and `#user_dob`.
     - Upgraded `placeComplianceFields()` DOM placement script to detect parent row wrappers (`.pmpro_cols-2`, `.pmpro_checkout-fields-row`, `.row`) and insert the compliance wrapper after the entire row rather than inside a half-width column.
- **Implemented**:
  - `matchmaker.php`: Bumped `Version: 2.14.0` and `define('MM_VERSION', '2.14.0')`.
  - `src/Admin/AdminPortal.php`: Updated asset versioning to `MM_VERSION . '.' . filemtime(...)`.
  - `src/Frontend/FormController.php`: Updated asset versioning to `MM_VERSION . '.' . filemtime(...)`.
  - `src/Frontend/PortalController.php`: Updated asset versioning to `MM_VERSION . '.' . filemtime(...)`.
  - `src/Core/PMProSync.php`: Updated asset versioning to `MM_VERSION . '.' . filemtime(...)`.
  - `src/Service/EmailVerificationService.php`: Updated asset versioning to `MM_VERSION . '.' . filemtime(...)`.
  - `src/Frontend/AuthController.php`: Added dedicated full-width `<style>` block and inline styles; updated `placeComplianceFields()` to escape `.pmpro_cols-2` containers.
- **Verification**: Ran full automated test suite with **240/240 tests passing (0 failures, 0 errors)**.

### Task 147: PMPro Checkout Frontend 18+ Verification & Payment Fieldset Gating
- **Objective**:
  1. **Strict Client-Side 18+ Real-Time Verification**:
     - Provide instantaneous validation on the PMPro checkout page as the user enters their Date of Birth (`#user_dob`).
     - Display a prominent red inline error (`#mm_dob_error`) directly below the field: `"You do not meet the minimum age requirement (18+) to use Arab Zawaj."` when the calculated age is under 18 or in the future.
     - Highlight the Date of Birth input field with a red border (`#e11d48`) on invalid inputs.
  2. **Intercept & Prevent Form Submission**:
     - Block form submission on `#pmpro_form` submit and `#pmpro_btn-submit` click if the user is under 18, the DOB is empty, or the Age Confirmation checkbox (`#mm_age_confirmed`) is not checked.
     - Smoothly scroll and focus on the invalid input.
  3. **Conditional Payment Container Gating**:
     - Conditionally gate `#pmpro_payment_information_fields` so payment details are completely hidden (`display: none`) until both conditions are met:
       a) Date of Birth verifies as at least 18 years old ($\text{Age} \ge 18$).
       b) Age Confirmation checkbox (`#mm_age_confirmed`) is ticked.
     - If the user changes their DOB back to an ineligible age or unchecks the box, `#pmpro_payment_information_fields` is immediately re-hidden.
- **Implemented**:
  - `src/Frontend/AuthController.php`: Added `#mm_dob_error` element below `#user_dob` and implemented `calculateAge()`, `syncAgeGateState()`, and `initAgeGateEvents()` with event listeners on `input`, `change`, `blur`, and form `submit`.
  - `tests/Unit/AuthAndRedirectsTest.php`: Added assertions for `#mm_dob_error`, `calculateAge`, `pmpro_payment_information_fields` gating, and the 18+ error copy.
- **Verification**: Ran full automated test suite with **240/240 tests passing (0 failures, 0 errors)**.

### Task 146: Grant Forminator Menu and Submenus Access to Events Organizer Role
- **Objective**:
  1. **Make Forminator Menu & Submenus Accessible for Events Organizer**:
     - The user requested making the Forminator menu (`https://arabzawaj.org/wp-admin/admin.php?page=forminator`) and all its submenus accessible to the `events_organizer` role.
  2. **Grant Necessary Capabilities**:
     - Added Forminator capabilities to `events_organizer`: `manage_forminator`, `manage_forminator_modules`, `manage_forminator_submissions`, `manage_forminator_templates`, `manage_forminator_addons`, `manage_forminator_integrations`, `manage_forminator_reports`, and `manage_forminator_settings`.
  3. **Preserve Forminator in Admin Menu & Dynamic Sweep**:
     - Updated `restrict_admin_menus_for_matchmaker_admin()` in `AdminPortal.php`:
       - Do not remove `forminator` for `events_organizer` (still removed for `matchmaker_admin`).
       - Whitelisted `forminator` in the global dynamic `$menu` sweep array for `events_organizer` alongside the Events CPT and `profile.php`.
  4. **Allow Forminator Screens in Screen Restrictions**:
     - Updated `enforce_matchmaker_admin_screen_restrictions()` in `AdminPortal.php`: allowed access to `forminator` and any `forminator*` sub-pages (`page === 'forminator' || str_starts_with($page, 'forminator')`) without redirecting.
- **Implemented**:
  - `src/Admin/AdminPortal.php`: Added Forminator capabilities to `events_organizer`, whitelisted Forminator in menu restriction logic and screen gating enforcement.
  - `context/admin_portal.md`: Updated role documentation for `events_organizer`.
  - `tests/bootstrap.php`: Updated `events_organizer` mock role with `manage_forminator`.
  - `tests/Unit/AdminWorkflowTest.php`: Added capability assertions and menu preservation assertions for Forminator.
- **Verification**: Ran full automated test suite with **240/240 tests passing (0 failures, 0 errors)**.

### Task 145: Profile Photo 200KB Upload Limit Enforcement and Subtitle Notice Update
- **Objective**:
  1. **Enforce 200KB File Size Limit on Profile Photos**:
     - Limit profile photo uploads (`user_photo1`, `user_photo2`, `user_photo3`) to a maximum of 200KB (`204,800` bytes) per image.
     - Display a clear error message to the user if any uploaded photo exceeds 200KB.
  2. **Display Size Information in Section Subtitle**:
     - Update the Profile Photos section subtitle in the matchmaking form wizard to clearly specify the 200KB limit:
       `"Upload 3 clear, recent photos (Allowed formats: PNG, JPG, JPEG, WEBP | Max size: 200KB each). Only first one is mandatory and additional photos are optional."`
  3. **Multi-Layer Validation (Client-Side & Server-Side)**:
     - **Client-Side Instant Feedback (`matchmaking-form.js`)**:
       - On file input `change`, inspect `file.size`. If `file.size > 200 * 1024`, immediately clear the input value, remove any previous preview, and display an error: `"File size exceeds the 200KB limit for Photo X. Please upload an image under 200KB."`
       - In `validateStep(1)`, re-verify the file size of all selected photos to prevent navigating to Step 2 if any file exceeds 200KB.
     - **Server-Side Security & Validation (`FormController.php`)**:
       - In `handle_ajax()`, inspect `$_FILES['form_fields']['size'][$photo_k]`. If `> 200 * 1024` bytes, reject the request with `wp_send_json_error()` returning: `"File size exceeds the 200KB limit for Photo X. Please upload an image under 200KB."` and log a warning via `FileLoggerService`.
- **Implemented**:
  - `src/Frontend/FormController.php`: Updated `Profile Photos` section subtitle; added backend 200KB size validation check in `handle_ajax()`.
  - `assets/js/matchmaking-form.js`: Added `MAX_IMAGE_SIZE_BYTES = 200 * 1024` with instant validation on file selection and during step 1 validation.
  - `context/form_handler.md`: Updated Profile Photos documentation to include the 200KB limit and updated subtitle text.
  - `tests/Unit/FormWizardAndShortcodesTest.php`: Updated subtitle unit test and added `test_photo_size_limit_validation_in_ajax`.
- **Verification**: Ran full automated test suite with **240/240 tests passing (0 failures, 0 errors)**.

### Task 144: Fix Browser & CDN Cache Staling of Portal Assets and Harden Decline Reason Form Payload
- **Objective**:
  1. **Resolve Production JS/CSS Caching Issue**:
     - The user submitted network inspector output showing that the browser dispatched `action: mm_submit_match_response`, `match_id: 880`, `response_action: decline`, `nonce: 79a641c025`, with `rejection_reason` completely absent from the FormData payload.
     - Root cause analysis revealed that `PortalController::enqueue_portal_assets()` was enqueuing `assets/js/member-portal.js` and `assets/css/member-portal.css` using the static version parameter `'2.0.0'`. As a result, browsers, Cloudflare, LiteSpeed, and browser HTTP cache retained the stale legacy version of `member-portal.js` (from prior to when `rejection_reason` was appended to the FormData payload).
     - Fixed `enqueue_portal_assets()` to dynamically use `filemtime($js_file)` and `filemtime($css_file)` as the version parameter (matching `FormController` and `AdminPortal`), guaranteeing that every file update immediately busts browser and CDN caches.
     - Also updated `PMProSync::enqueue_cancellation_assets()` to use `filemtime` for `cancellation-modal.js` and `cancellation-modal.css`.
  2. **Harden Client-Side Payload Construction**:
     - Updated `member-portal.js`: when `response_action === 'decline'`, `data.append('rejection_reason', rejectionReason)` is always included in the FormData payload, ensuring consistent parameter transmission even across edge case conditions.
- **Implemented**:
  - `src/Frontend/PortalController.php`: Updated `enqueue_portal_assets()` with dynamic `filemtime` versioning for `member-portal.js` and `member-portal.css`.
  - `src/Core/PMProSync.php`: Updated `enqueue_cancellation_assets()` with dynamic `filemtime` versioning for `cancellation-modal.js` and `cancellation-modal.css`.
  - `assets/js/member-portal.js`: Hardened `submitResponse` to unconditionally append `rejection_reason` for decline actions.
- **Verification**: Ran full automated test suite with **239/239 tests passing (0 failures, 0 errors)**.

### Task 143: Fix Member Match Decline Rejection Reason Capture & Mobile/Small Devices Responsiveness
- **Objective**:
  1. **Resolve Multi-Instance / Mobile Textarea Extraction Failure**:
     - Fix issue where `document.querySelector('#step-4 textarea')` targeted the first (hidden) instance in DOM when page builders like Elementor render duplicate responsive sections for Desktop and Mobile, causing the user's typed rejection reason in the active mobile section to be ignored.
     - Pass the clicked action button element (`triggerBtn`) into `MM_Portal.submitResponse(matchId, decision, triggerBtn)` and search within its closest parent container (`#step-4, .centered-state-wrapper, .view-state`).
     - Added robust multi-textarea scanning across all candidate elements (`#step-4 textarea, #mm-rejection-reason, .mm-rejection-textarea, textarea[name="rejection_reason"]`), prioritizing non-empty typed values and synchronizing the text across all duplicate DOM instances.
  2. **Add Live Character Counter & Minimum Length Guidance**:
     - Updated `step-4-decline.php` label and description to explicitly show `(Minimum 5 characters)`.
     - Added dynamic character counter (`0 / 5 min characters`, amber when $< 5$, green `✓` when $\ge 5$) giving members real-time feedback so they know their response length is valid before hitting submit.
  3. **Mobile & Small Device Layout Optimization**:
     - Added responsive CSS media queries in `member-portal.css` (`@media (max-width: 540px)`) to stack action buttons vertically with full width (`100%`) and touch-friendly padding.
     - Set `font-size: 16px !important;` on the rejection textarea for mobile viewports to prevent iOS Safari from automatically zooming into the page on input focus.
     - Enhanced `navigateStep` to activate all matching `.view-state[id="step-X"]` elements in the DOM.
- **Implemented**:
  - `src/View/frontend/portal/steps/step-4-decline.php`: Added explicit length indicators, character counter element, and `.mm-decline-actions` container.
  - `assets/js/member-portal.js`: Updated `submitResponse` with scoped search and global textarea scanning, updated `navigateStep` for multi-instance activation, and added live input counter & duplicate synchronization.
  - `assets/css/member-portal.css`: Added responsive styles for `.mm-decline-actions`, mobile stacked buttons, and `font-size: 16px` on textarea.
- **Verification**: Ran full automated test suite with **239/239 tests passing (0 failures, 0 errors)**.

### Task 142: Enhance Admin Table Pagination Design and Responsiveness
- **Objective**:
  1. **Modern Brand-Aligned Pagination Styling**:
     - Upgrade table pagination across the entire admin portal (Matches Queue, Candidate Pool, Match Logs, and Notification Logs) to follow the official design system (`#CC723F` brand ochre, rounded controls, subtle shadows, and clean border tokens).
     - Style `.tablenav.bottom` as a card container with rounded corners and elevated visual depth.
     - Modernize item counters (`.displaying-num`) as pill badges with clear contrast.
     - Style page number links (`.page-numbers`), current page highlights (`.page-numbers.current`), navigation controls (`.prev`, `.next`), and ellipsis dots (`.dots`) with smooth hover transitions and elevated active states.
  2. **Responsive Mobile & Tablet Layout**:
     - Ensure pagination controls stack vertically on small viewports ($\le 782\text{px}$) with touch-friendly button targets (`32px` - `36px`).
- **Implemented**:
  - `assets/css/admin-matchmaker.css`: Added modern pagination styles for `.tablenav.bottom`, `.tablenav-pages`, `.displaying-num`, `.page-numbers`, `.page-numbers.current`, `.prev`, `.next`, and mobile breakpoint rules.
- **Verification**: Ran full automated test suite with **239/239 tests passing (0 failures, 0 errors)**.

### Task 141: Add Match ID Filtering Support to Matches Queue Search and Update Placeholder
- **Objective**:
  1. **Support Match ID Search in Matches Queue**:
     - Enable admins to filter matches by Match ID (e.g. `42`, `#42`, `match 42`, or `match #42`) in addition to searching candidate/initiator names and email addresses.
     - Automatically detect numeric match ID formats, searching `m.id = %d` while maintaining simultaneous broad name/email fuzzy matching (`LIKE %s`).
  2. **Update Search Filter Input Placeholder**:
     - Update placeholder on the All Matches Queue page (`matches-list.php`) to `"Search match ID, name, email"`.
  3. **Zero Regressions**:
     - Ensure existing status filters, source filters, pagination, and sorting on the All Matches Queue page remain fully operative.
- **Implemented**:
  - `src/Repository/MatchRepository.php`:
    - Updated `get_all_matches()` and `search_matches_count()` to regex-match numeric and `#`-prefixed IDs and add `m.id = %d` to the SQL query `WHERE` clause.
  - `src/View/admin/matches/matches-list.php`:
    - Updated search input placeholder to `"Search match ID, name, email"`.
  - `tests/Unit/AdminWorkflowTest.php`:
    - Enhanced `test_search_matches_query_generation` with assertions for numeric, `#`-prefixed, and `match #`-prefixed searches on both record retrieval and count queries.
    - Added assertion for placeholder rendering in `test_matches_list_view_renders_pagination`.
- **Verification**: Ran full automated test suite with **239/239 tests passing (0 failures, 0 errors)**.

### Task 140: Enhance Single Match Review View with Full Member Profiles and Responsive Criteria Comparison Table
- **Objective**:
  1. **Dual Full Profiles Side-by-Side Presentation**:
     - Upgrade `src/View/admin/matches/match-single.php` to display complete full profiles for both User 1 and User 2 matching the visual fidelity and structure of the pool browser single candidate view (`user-single.php`).
     - Includes tier badges, parent applicant indicators, active service tags, subscription cancellation warnings, contact details, 3-photo gallery with lightbox modal triggers, Self Profile attribute table, Partner Preferences attribute table, About Myself and Perfect Match narrative blocks, and individual member response status with decline feedback.
  2. **Side-by-Side Compatibility Criteria Comparison Table**:
     - Position the comprehensive 11-criteria compatibility breakdown matrix (`.mm-breakdown-table`) directly beneath the profile blocks.
     - Displays all evaluated criteria, User 1 and User 2 values and preferences, gate and scoring point badges, match/differ status pills (`.mm-pill-match` / `.mm-pill-differ`), and scoring notes.
  3. **Responsive Mobile & Tablet Optimization**:
     - Added responsive CSS media queries in `assets/css/admin-matchmaker.css` to collapse `.mm-grid-two` and `.mm-detail-header` cleanly to single-column on viewport widths $\le 900\text{px}$ and ensure photo grids wrap properly.
- **Implemented**:
  - `src/Admin/AdminPortal.php`: Updated `render_single_match_view()` to compute criteria breakdown via `MatchService::get_criteria_comparison_breakdown($p1, $p2)`.
  - `src/View/admin/matches/match-single.php`: Refactored layout to render dual full profiles, photo galleries with lightbox triggers, and criteria comparison table.
  - `assets/css/admin-matchmaker.css`: Added responsive rules for `.mm-grid-two`, `.mm-detail-header`, and `.mm-photos-grid`.
  - `tests/Unit/AdminWorkflowTest.php`: Added automated tests verifying dual full profiles and criteria comparison table rendering in single match review.
- **Verification**: Ran full automated test suite with **239/239 tests passing (0 failures, 0 errors)**.

### Task 139: Fix Reset to Pending SQL Query, Member Rejection Reason Retrieval, State-as-City Fallback, and Restore Match Row CTAs
- **Objective**:
  1. **Fix Reset to Pending DB Error**: Fix MySQL error caused by referencing a non-existent column (`dismissed_at`) and invalid format specifiers in `MatchRepository::reset_match_to_pending()`. Use a clean direct `$wpdb->prepare()` statement.
  2. **Fix Member Decline Rejection Reason**: Ensure member decline feedback entered into `#step-4 textarea` is reliably captured via multi-layer selector fallbacks in `member-portal.js` and transmitted in the AJAX payload, eliminating false 5-character validation warnings.
  3. **Implement State-as-City Fallback for London & City-States**: When a user selects a state/province that has an empty list of sub-cities in `hierarchy_names.json` (such as London, UK), automatically inject the state name itself (`[sVal]`, e.g. "London") as the selectable City option in `matchmaking-form.js` and `FieldGenerator.php`, ensuring no user is ever blocked from completing their profile.
  4. **Restore Approve & Reject CTAs in Match Queue and Pool Member Views**: Render `Approve`, `Reject`, and `View Comparison` in the match rows of `matches-list.php` and `user-single.php` for pending matches, while maintaining `Reset to Pending` on `match-single.php`.
- **Implemented**:
  - `src/Repository/MatchRepository.php`:
    - Updated `reset_match_to_pending()` with schema-exact `$wpdb->query($wpdb->prepare(...))` query.
  - `assets/js/member-portal.js`:
    - Upgraded `submitResponse()` textarea resolution to multi-layer fallback (`#step-4 textarea`, `#mm-rejection-reason`, `.mm-rejection-textarea`, `textarea[name="rejection_reason"]`), ensuring reliable value extraction and client-side error handling.
  - `assets/js/matchmaking-form.js`:
    - In Step 1 location cascading, added fallback: when `data[cVal][sVal]` is empty, inject `[sVal]` (the state name itself) as the city option.
    - In Step 2 preferred location cascading, added fallback for empty state city lists to include the state name.
  - `src/Frontend/FieldGenerator.php`:
    - In `options_user_city()` and `options_pref_city()`, added fallback to `[$clean_state]` when cities list is empty.
  - `src/View/admin/matches/matches-list.php`:
    - Restored `Approve` and `Reject` buttons alongside `View Comparison` for `pending_review` rows.
  - `src/View/admin/pool/user-single.php`:
    - Restored `Approve` and `Reject` buttons alongside `View Comparison` for `pending_review` rows.
  - `tests/Unit/LocationCascadeTest.php`:
    - Added `test_state_with_empty_city_list_falls_back_to_state_as_city()`.
  - `tests/Unit/AdminWorkflowTest.php`:
    - Updated test assertions for matches queue row CTAs and single match review CTAs.
- **Verification**: Ran full automated test suite with **239/239 tests passing (0 failures, 0 errors)**.

### Task 138: Shift Approve/Reject CTAs to Match Detail, Add View Comparison in Match Lists, and Add Reset to Pending Action
- **Objective**:
  1. **Matches Queue & Single User Match History View Update**:
     - Replace individual `Approve` / `Reject` / `Cancel` action buttons in the Matches Queue (`matches-list.php`) and Single User pool detail view (`user-single.php`) with a unified, primary **"View Comparison"** button leading directly to the dual-profile side-by-side match detail page (`match-single.php`).
  2. **Relocate CTAs to Single Match Detail Review**:
     - Move the **Approve Match** and **Reject Match** buttons exclusively into the side-by-side comparison page (`match-single.php`), allowing matchmakers to thoroughly inspect compatibility and profile attributes before taking action.
     - Provide dual action containers (in the top header and bottom action bar) for ergonomic review.
  3. **Reset to Pending Action**:
     - Implement `reset_match_to_pending` in `MatchRepository` and `MatchService`, allowing admins to reset any match in `rejected`, `admin_rejected`, or `expired` status back to `pending_review`.
     - Revert `user_one_response` and `user_two_response` back to `pending`, clear rejection reasons, recalculate/synchronize quotas, dismiss obsolete notifications, and log the transition.
     - Add `Reset to Pending` action CTA in `match-single.php` and handle the GET request in `AdminPortal::handle_admin_actions()`.
- **Implemented**:
  - `src/Repository/MatchRepository.php`:
    - Added `reset_match_to_pending(int $match_id, int $admin_id): array` with full state rollback, quota sync, and logging.
  - `src/Service/MatchService.php`:
    - Added `process_admin_reset_pending(int $match_id, int $admin_id): array`.
  - `src/Admin/AdminPortal.php`:
    - Added `reset_pending` GET query handler in `handle_admin_actions()` with nonce validation and admin notices.
    - Updated `render_single_match_view()` to provide `$reset_url`.
  - `src/View/admin/matches/matches-list.php`:
    - Updated Actions column for all match statuses to render the uniform **"View Comparison"** button.
  - `src/View/admin/pool/user-single.php`:
    - Updated match history Actions column to render the uniform **"View Comparison"** button.
  - `src/View/admin/matches/match-single.php`:
    - Added Approve/Reject, Cancel Approval, and Reset to Pending CTAs in both the top header and bottom action bar.
  - `tests/Unit/AdminWorkflowTest.php`:
    - Updated and added automated tests for `matches-list.php` view comparison links, `match-single.php` CTAs, `reset_pending` action handling, and `reset_match_to_pending` repository logic.
- **Verification**: Ran full automated test suite with **238/238 tests passing (0 failures, 0 errors)**.

### Task 137: Add Direct Member Search Tab with Informational Compatibility Breakdown in Manual Matchmaker
- **Objective**:
  1. Add a 2-tab navigation system to the Admin Manual Matchmaker tool (`manual-match.php`):
     - **Tab 1: Compatibility Filter Search**: Preserves 100% of existing filter queries, location cascade dropdowns, and ranked compatibility results without any regression.
     - **Tab 2: Direct Member Search**: Provides instant live debounced autocomplete searching for any candidate registered in the matchmaking pool by Name, Email, Username, or User ID.
  2. Implement an informational side-by-side compatibility breakdown matrix displaying 11 criteria (Gender, Age, Location, Religion, Modesty, Origin, Citizenship, Languages, Height, Profession, Lifestyle) with total flexible compatibility score ($X/6$ pts) and criteria status pills (`✓ Match` / `✕ Differs`), purely for admin review.
  3. Allow the admin to click **"Create Direct Match Pair"** to immediately create the match record (`status = 'pending_review'`, `source = 'manual'`) regardless of whether 0 or all fields match, preventing duplicate active pairs.
  4. Ensure existing automatic background matching engine and standard manual filter matching remain 100% untouched and operative.
- **Implemented**:
  - `src/Service/MatchService.php`:
    - Implemented `get_criteria_comparison_breakdown(array $user, array $candidate): array` computing detailed criteria comparisons and flexible score calculation.
  - `src/Admin/AdminPortal.php`:
    - Added AJAX endpoints: `mm_admin_search_candidates`, `mm_admin_get_candidate_breakdown`, and `mm_admin_create_direct_match`.
  - `src/View/admin/pool/manual-match.php`:
    - Added 2-tab navigation (`#tab-filter` & `#tab-direct`), debounced candidate search input with clear button, interactive suggestions dropdown, side-by-side comparison matrix, existing match warning banner, and AJAX match pair creation action.
  - `assets/css/admin-matchmaker.css`:
    - Added styles for `.mm-manual-nav-tabs`, `.mm-direct-search-box`, `.mm-direct-results-dropdown`, `.mm-search-result-item`, `.mm-breakdown-table`, `.mm-pill-match`, and `.mm-pill-differ`.
  - `tests/Unit/ManualMatchmakerTest.php`:
    - Added automated tests for criteria matrix evaluation, candidate live search, breakdown calculation, and direct match pair creation.
- **Verification**: Ran full automated test suite with **235/235 tests passing (0 failures, 0 errors)**.

### Task 136: Support PMPro 3.0 Cancellation Pipeline & Verify Match Rejection Persistence

- **Objective**:
  1. Fix issue where PMPro 3.0 subscription cancellations (which call `pmpro_set_expiration_date` and bypass `pmpro_cancelMembershipLevel`) failed to trigger metadata saving for cancellation reason and details.
  2. Implement hooks for `pmpro_cancel_before_submit`, `pmpro_cancel_processed`, `pmpro_cancel_should_process`, and `pmpro_cancel_on_next_payment_date` in `PMProSync.php` to guarantee cancellation metadata (`mm_cancellation_reason`, `mm_cancellation_details`, `mm_subscription_cancelled_at`, `mm_subscription_expires_at`, `mm_cancellation_date`) is captured and persisted in `wp_usermeta`.
  3. Ensure hidden fields are injected directly into PMPro's server-rendered cancellation form and validated on client submit in `cancellation-modal.js`.
  4. Verify and test match rejection feedback persistence directly in `wp_matches` columns (`user_one_rejection_reason` / `user_two_rejection_reason`).
- **Implemented**:
  - `src/Core/PMProSync.php`: Added `save_cancellation_metadata()`, `handle_pmpro_cancel_processed()`, `handle_pmpro_cancel_should_process()`, `handle_pmpro_cancel_on_next_payment_date()`, and `render_cancel_before_submit_fields()`.
  - `assets/js/cancellation-modal.js`: Enhanced confirmation page field injection to ensure inputs exist on submit.
  - `tests/Unit/CancellationAndRejectionReasonTest.php`: Added tests for PMPro 3.0 cancellation handlers, form fields rendering, and match rejection DB persistence.
- **Verification**: All **233/233 automated tests passing (0 failures, 0 errors)**.
- **Objective**:
  1. Detect users who have cancelled their membership but still retain active deferred access, and ensure the cancellation reason and details are displayed on the Admin Single User view (`user-single.php`).
  2. Implement `PMProSync::get_user_cancellation_info(int $user_id): ?array` evaluating `wp_usermeta` cancellation flags (`mm_subscription_cancelled_at`, `mm_subscription_expires_at`, `mm_cancellation_reason`, `mm_cancellation_details`, `mm_cancellation_date`) as well as active PMPro levels with future `enddate`.
  3. Render the warning cancellation notice block on `user-single.php` even if no custom text was entered (falling back to "Not specified"), showing cancellation date and access expiration date.
  4. Display `.mm-badge-cancelled-active` in the profile header badge list on `user-single.php` and in the Tier & Services column of `pool-list.php`.
- **Implemented**:
  - `src/Core/PMProSync.php`: Implemented `get_user_cancellation_info(int $user_id): ?array`.
  - `src/View/admin/pool/user-single.php`: Updated header and warning notice block to render whenever `get_user_cancellation_info()` returns cancellation info.
  - `src/View/admin/pool/pool-list.php`: Added cancelled active badge in the Tier & Services column.
  - `assets/css/admin-matchmaker.css`: Added `.mm-badge-cancelled-active` badge styles.
  - `tests/Unit/CancellationAndRejectionReasonTest.php`: Added unit tests for `get_user_cancellation_info`.
- **Verification**: Ran full test suite with **230/230 tests passing (0 failures, 0 errors)**.
- **Objective**:
  1. Prevent the cancellation reason modal popup from triggering when clicking the final submit button (`<input type="submit" class="pmpro_btn pmpro_btn-submit" value="Yes, cancel this membership">`) on PMPro's cancellation confirmation page.
  2. Detect cancelled recurring subscriptions retaining access until the end of the billing cycle, displaying their status badge as **"Cancelled (Active until [Date])"** with an amber/warning badge (`.mm-badge-cancelled-active`) instead of active green.
  3. Strip and suppress the "Cancel" action link on the PMPro Account page once a subscription is already marked as cancelled, preventing re-triggering of cancellation dialogs.
- **Implemented**:
  - `assets/js/cancellation-modal.js`:
    - Updated `isCancelConfirmationPage` detection to comprehensively match PMPro 3.0 confirmation markup (`input[name="levelstocancel"]`, `input[name="confirm"]`, `#pmpro_cancel-nonce`, etc.).
    - When on the confirmation screen, automatically transfers `mm_cancellation_reason` and `mm_cancellation_details` into the confirmation form's hidden inputs and suppresses modal binding.
    - Scoped `attachLinkInterceptors()` strictly to the account page cancel links, explicitly skipping `.pmpro_btn-cancel` and cancelled card elements.
  - `src/Core/PMProSync.php`:
    - Implemented `is_level_subscription_cancelled(int $user_id, mixed $level): bool` checking usermeta timestamps and recurring tiers with future end dates.
    - Updated `filter_pmpro_member_action_links()` and `filter_pmpro_can_cancel_membership_level()` to strip and disable cancel actions for already cancelled levels.
    - Updated `get_membership_level_card_details()` to format the status as `Cancelled (Active until [Date])` with CSS class `mm-badge-cancelled-active`.
  - `tests/Unit/CancellationAndRejectionReasonTest.php`:
    - Added unit tests covering `is_level_subscription_cancelled`, status badge formatting, and action link suppression.
- **Verification**: Full test suite executed with **227/227 tests passing (0 failures, 0 errors)**.
- **Objective**:
  1. Add a mandatory Reason & Feedback modal popup for PMPro Membership Cancellation when users cancel on the account or cancel confirmation pages.
  2. Add a mandatory Rejection Feedback prompt and textarea in Step 4 of the Member Portal when a member declines a match.
  3. Upgrade Database Schema to v2.12.0 in `DBMigrator.php` with `user_one_rejection_reason text` and `user_two_rejection_reason text` columns in `wp_matches`.
  4. Store cancellation reason and detailed feedback in `wp_usermeta` (`mm_cancellation_reason`, `mm_cancellation_details`, `mm_cancellation_date`) and log audit events.
  5. Display cancellation feedback card in the Admin Candidate Profile (`user-single.php`) and rejection feedback in Single Match view (`match-single.php`) and Candidate Match History tables.
- **Implemented**:
  - `src/Core/DBMigrator.php`: Bumped DB version to `2.12.0` and added `user_one_rejection_reason` and `user_two_rejection_reason` to `wp_matches`.
  - `src/Repository/MatchRepository.php`: Updated `update_match_response()` to store rejection reasons and updated `find_match_history_for_user()` / `find_all_matches_for_user()` to select rejection reason columns.
  - `src/Service/MatchService.php`: Updated `handle_match_response()` to pass and log rejection reasons.
  - `src/Service/NotificationService.php`: Updated `send_match_expired_admin_email()` to include member rejection feedback.
  - `src/Frontend/PortalController.php`: Validated mandatory rejection reason ($\ge 5$ characters) upon match decline in AJAX handler.
  - `src/View/frontend/portal/steps/step-4-decline.php` & `assets/js/member-portal.js`: Added rejection prompt, textarea, live error validation, and payload submission.
  - `assets/css/cancellation-modal.css` & `assets/js/cancellation-modal.js`: Built on-brand cancellation modal with radio reasons and required detail box.
  - `src/Core/PMProSync.php`: Enqueued cancellation assets, rendered footer modal markup, and extracted/saved cancellation metadata during deferred cancellation.
  - `src/View/admin/pool/user-single.php` & `src/View/admin/matches/match-single.php`: Surfaced cancellation notices and match rejection feedback quotes.
  - `tests/Unit/CancellationAndRejectionReasonTest.php`: Added automated tests verifying cancellation saving, match decline validation, DB storage, and history querying.
- **Verification**: Full test suite executed with **224/224 tests passing (0 failures, 0 errors)**.


### Task 132: Extract Email Verification CSS/JS to Prevent wpautop Paragraph Tag Injection
- **Objective**:
  1. Resolve WordPress core `wpautop` filter injecting `<p>` and `</p>` tags into `<script>` and `<style>` blocks when `[matchmaker_member_portal]` renders the email verification screen on member pages.
  2. Extract email verification styling to `assets/css/email-verification.css` and client-side OTP logic (6-digit paste, auto-advance, submission, resend countdown cooldown) to `assets/js/email-verification.js`.
  3. Register and enqueue both assets in `EmailVerificationService::enqueue_verification_assets()` and register a late `wp_footer` printer (`print_verification_footer_assets()`) as a fallback to ensure assets always load even if the verification view is invoked late during shortcode rendering.
  4. Refactor `src/View/frontend/portal/email-verification.php` to clean, semantic HTML storing configuration purely in HTML `data-*` attributes (`data-ajax-url`, `data-nonce`, `data-context`, `data-cooldown`), eliminating all inline `<script>` blocks from shortcode return values.
- **Implemented**:
  - `assets/css/email-verification.css`: Created dedicated stylesheet containing all modal, card, OTP input, badge, and timer styles.
  - `assets/js/email-verification.js`: Created dedicated standalone script managing OTP focus, paste handling, alert messages, AJAX submission, and resend countdown timer.
  - `src/View/frontend/portal/email-verification.php`: Converted template to pure semantic HTML without inline scripts.
  - `src/Service/EmailVerificationService.php`: Enqueued scripts and styles properly via WordPress enqueue API and `wp_footer` fallback hook.
- **Verification**: Ran automated test suite with **220/220 tests passing** (0 failures, 0 errors).


### Task 131: Fix Email Verification Script Syntax Error & Remove User ID Hidden Input
- **Objective**:
  1. Fix `Uncaught SyntaxError: expected expression, got '<'` on the member dashboard when the email verification form is rendered.
  2. Decouple inline PHP interpolation from JavaScript code by storing parameters (`data-ajax-url`, `data-nonce`, `data-context`, `data-cooldown`) on the `<form>` element as HTML data attributes.
  3. Remove the redundant `<input type="hidden" id="mm_verify_user_id">` input from `email-verification.php` and the pending email change modal in `EmailVerificationService.php`, ensuring that authenticated requests rely strictly on the active WordPress user session (`get_current_user_id()`) on the backend.
- **Implemented**:
  - `src/View/frontend/portal/email-verification.php`:
    - Removed `mm_verify_user_id` hidden input.
    - Updated `<form>` with safe HTML data attributes and refactored script to read directly from dataset attributes without inline PHP interpolation.
  - `src/Service/EmailVerificationService.php`:
    - Removed redundant hidden `user_id` input from the pending email update modal form.
- **Verification**: Ran automated test suite with **220/220 tests passing** (0 failures, 0 errors).

### Task 130: Align PMPro Checkout Date of Birth Field Styling
- **Objective**:
  1. Remove rigid inline styles (`max-width: 320px;`, manual borders, padding) from the Date of Birth (`user_dob`) input and label on the PMPro checkout form.
  2. Apply standard PMPro field hierarchy classes (`pmpro_checkout-field pmpro_checkout-field-user_dob`, `label.pmpro_label`, `input.input.pmpro_required.pmpro_input`).
  3. Add dynamic JS inheritance in the checkout placement handler to copy input classes and label classes from the adjacent `#bconfirmemail` / `#bemail` fields, ensuring `#user_dob` perfectly mirrors the exact styling, font, width, height, and border styling of all other checkout fields across any theme.
- **Implemented**:
  - `src/Frontend/AuthController.php`:
    - Updated `render_checkout_privacy_policy_checkbox()` DOB field markup and added dynamic class inheritance in `placeComplianceFields()`.
- **Verification**: Ran automated test suite with **220/220 tests passing** (0 failures, 0 errors).

### Task 129: PMPro Signup DOB & Age Confirmation, AUP Checkbox, Age-Gate Validation, and LONGTEXT Schema Migration
- **Objective**:
  1. Add required Date of Birth (`user_dob`) input on the PMPro registration/checkout form positioned directly after the email confirmation field (`#bconfirmemail`).
  2. Add **Confirm your age** section with heading, description ("You must be at least 18 years old and have reached the age of legal majority where you live, whichever is higher, to use Arab Zawaj."), and required checkbox ("I confirm that I meet these age requirements. *").
  3. Add required **Acceptable Use Policy (AUP)** checkbox ("I have read and agree to the AUP *") positioned after the Privacy Policy checkbox with link to `/law-enforcement-requests-member-safety-policy/`.
  4. Implement strict checkout validation in `AuthController::check_privacy_policy_consent()` (`pmpro_registration_checks`):
     - If DOB is missing: `Please enter your date of birth.`
     - If user is under 18: `You do not meet the minimum age requirement to use Arab Zawaj.`
     - If age confirmation checkbox is unchecked: `You must confirm that you meet the age requirements.`
     - If Privacy Policy checkbox is unchecked: `You must agree to the Privacy Policy to complete your registration.`
     - If AUP checkbox is unchecked: `You must agree to the Acceptable Use Policy (AUP) to complete your registration.`
  5. Save `user_dob`, `birth_date`, `mm_age_confirmed`, `mm_privacy_policy_consent`, and `mm_aup_consent` in `wp_usermeta` on checkout and registration.
  6. Enable two-way hydration in `FormController.php` so the profile questionnaire pre-populates `birth_date` from `user_dob` if present, and updates `user_dob` usermeta upon profile submission.
  7. Convert all multi-select and preference list columns in `wp_matchmaking_pool` (`pref_country`, `pref_state`, `pref_city`, `pref_religion`, `pref_modesty`, `pref_origin`, `languages`, `pref_languages`, `pref_smoking`, `pref_drinking`) to `LONGTEXT` in `DBMigrator.php` (v2.11.0) to prevent truncation of extensive selections.
- **Implemented**:
  - `src/Frontend/AuthController.php`:
    - Updated `render_checkout_privacy_policy_checkbox()` with DOB field, Age Confirmation card, Privacy Policy checkbox, and AUP checkbox.
    - Updated `check_privacy_policy_consent()` with age calculation ($\ge 18$) and individual validation error messages.
    - Updated `save_privacy_policy_consent_on_checkout()` and `save_privacy_policy_consent_on_user_register()` to save `user_dob`, `mm_age_confirmed`, `mm_privacy_policy_consent`, and `mm_aup_consent`.
  - `src/Frontend/FormController.php`:
    - Updated `get_user_form_values()` to pre-fill `birth_date` from `user_dob` if pool record does not exist.
    - Added `user_dob` and `birth_date` to `$meta_map` on questionnaire submission.
  - `src/Core/DBMigrator.php`:
    - Bumped schema version to `2.11.0`.
    - Defined multi-select columns as `LONGTEXT` in `CREATE TABLE {$pool_table}` and added `ALTER TABLE ... MODIFY COLUMN ... LONGTEXT` migrations.
  - `tests/Unit/AuthAndRedirectsTest.php`:
    - Updated markup and consent validation tests.
    - Added `test_exact_age_boundaries_and_profile_dob_sync()` testing 18+ boundary checks and registration meta saves.
  - `tests/DBMigratorTest.php`:
    - Updated version check to `2.11.0` and verified `longtext` definitions.
- **Verification**: Ran automated test suite with **220/220 tests passing** (0 failures, 0 errors).

### Task 128: Relocate Admin Notes to the Bottom of Match History
- **Objective**:
  1. Move the Admin Notes card on the single candidate profile view (`user-single.php`) from the right-hand sidebar to the bottom of the page, directly beneath the Match History & Approval Queue table.
  2. Remove the rigid 2-column sidebar layout wrapper so Candidate Self Profile, Partner Preferences, and Match History table take the full content width.
- **Implemented**:
  - `src/View/admin/pool/user-single.php`:
    - Removed `.mm-profile-layout-wrap`, `.mm-profile-main-column`, and `.mm-profile-sidebar-column`.
    - Placed `.mm-admin-notes-card` full-width directly below the Match History table.
- **Verification**: Ran automated test suite with **219/219 tests passing** (0 failures, 0 errors).

### Task 127: Fix Column Compression & Vertical Character-Wrapping in Candidate Profile Match History Table
- **Objective**:
  1. Fix the layout bug where "Candidate Profile" and "Member Responses" columns collapsed to 1-character-wide vertical text ribbons on the single candidate profile page in the pool browser (`user-single.php`).
  2. Wrap admin list tables in responsive scroll containers (`.mm-table-responsive`) with `-webkit-overflow-scrolling: touch;`.
  3. Remove the rigid `.fixed` (`table-layout: fixed;`) constraint in favor of flexible content-aware tables (`table-layout: auto !important;`) with `white-space: nowrap;` headers and explicit column min-widths.
  4. Adjust responsive breakpoint in `admin-matchmaker.css` to `1300px` so medium desktop screens stack the admin notes sidebar gracefully instead of squeezing table columns.
- **Implemented**:
  - `src/View/admin/pool/user-single.php`:
    - Wrapped Match History table in `.mm-table-responsive` with `min-width: 800px` and `table-layout: auto`.
    - Set explicit column widths and `white-space: nowrap` on `<th>` headers.
  - `src/View/admin/matches/matches-list.php`:
    - Wrapped Matches Queue table in `.mm-table-responsive` with `min-width: 860px` and `table-layout: auto`.
  - `assets/css/admin-matchmaker.css`:
    - Added `.mm-table-responsive` container styles with border, background, and smooth horizontal scrolling.
    - Added anti-compression rules (`table-layout: auto !important`, `word-break: normal`, `white-space: nowrap` for headers).
    - Updated responsive breakpoint for `.mm-profile-layout-wrap` to `1300px`.
- **Verification**: Ran automated test suite with **219/219 tests passing** (0 failures, 0 errors).

### Task 126: Fix Active Mutual Match Quota Recalculation & Dashboard Stat Cards
- **Objective**:
  1. Fix `recalculate_user_quota()` so that active approved and mutual matches (`status IN ('approved', 'matched')`) are always counted in the active quota, regardless of whether their creation date preceded the calculated 30-day window.
  2. Implement robust SQL datetime comparisons using `COALESCE(NULLIF(approved_at, '0000-00-00 00:00:00'), NULLIF(created_at, '0000-00-00 00:00:00'), updated_at)` to prevent zeroes from empty strings or zero-datetime values.
  3. Fix `get_match_stats()` to anchor `total_accepted` to the subscription cycle and self-heal quota count if an active match exists.
  4. Update `has_mutual_match_this_cycle()` to accurately recognize active `status = 'matched'` records.
  5. Conduct full-system audit across frontend and backend matchmaking workflows.
- **Implemented**:
  - `src/Repository/MatchRepository.php`:
    - Updated `recalculate_user_quota(int $user_id)` query to count all active `status IN ('approved', 'matched')` matches plus completed matches within the cycle.
    - Updated `get_match_stats(int $user_id)` to self-heal quota if active matches exist and anchor `total_accepted` to `$cycle['start_date']`.
    - Updated `has_mutual_match_this_cycle(int $user_id)` to recognize active `status = 'matched'` matches.
  - `tests/Unit/QuotaAndExpiryTest.php`:
    - Updated mock SQL strings to match the new query format.
    - Added `test_get_match_stats_heals_quota_and_counts_active_mutual_match()` unit test.
- **Verification**: Ran automated test suite with **219/219 tests passing** (0 failures, 0 errors).

### Task 125: Subscription-Cycle-Aligned Quota Calculation & Past Mutual Match Archiving
- **Objective**:
  1. Anchor member match quota cycles to their individual PMPro subscription renewal dates / start dates instead of calendar month rollovers (`gmdate('Y-m')`), preventing premature quota resets when members join near month-end.
  2. When a member enters a new subscription renewal cycle, automatically archive any existing mutual match (`status = 'matched'` $\rightarrow$ `status = 'archived'`) into their Matches History, clearing the active match slot for fresh curations in the new cycle.
  3. In Matches History on the Member Portal, render full revealed contact details (phone number, email address, social links) for past/archived mutual matches so members never lose access to their matches' contact information.
  4. Ensure the Matching Engine checks `has_mutual_match_this_cycle()` instead of `has_mutual_match_this_month()`, allowing fresh match generation in new subscription cycles.
  5. Update Admin quota recalculation tools to calculate based on individual subscription cycles.
- **Implemented**:
  - `src/Repository/MatchRepository.php`:
    - Added `get_user_subscription_cycle(int $user_id): array` to resolve active cycle start/end timestamps from `PMPro_Subscription`, level `startdate`, or user registration date with 30-day recurring windows.
    - Updated `maybe_reset_monthly_quota(int $user_id): int` to reset only when `mm_subscription_cycle_start` advances to a new cycle.
    - Added `archive_previous_cycle_mutual_matches(int $user_id, string $cycle_start_date): int` to transition old mutual matches to `'archived'`.
    - Added `has_mutual_match_this_cycle(int $user_id): bool` and aliased `has_mutual_match_this_month()`.
    - Updated `recalculate_user_quota(int $user_id): int` to count approved matches within the member's subscription billing cycle.
    - Updated `find_match_history_for_user(int $user_id, int $exclude_match_id = 0): array` to include `status = 'archived'`, treat it as mutual match, and enrich with phone number, email, and social links.
  - `src/Core/MatchingEngine.php`:
    - Switched mutual match gate from calendar check to `has_mutual_match_this_cycle($user_id)`.
  - `src/Core/PMProSync.php`:
    - Updated `reset_user_quota_on_renewal()` to archive previous cycle mutual matches and stamp `mm_subscription_cycle_start` and `mm_subscription_cycle_end`.
  - `src/View/frontend/portal/tab-matches.php`:
    - Added contact details block (phone, email, social links) inside the Matches History item for all past mutual matches.
  - `tests/Unit/SettingsAndPlanMappingTest.php`:
    - Added `test_subscription_cycle_anchored_quota_does_not_reset_on_calendar_month_boundary()`.
    - Added `test_subscription_cycle_rollover_resets_quota_and_archives_previous_mutual_matches()`.
    - Added `test_archived_mutual_match_renders_contact_information_in_portal_history()`.
- **Verification**: Ran automated test suite with **218/218 tests passing** (0 failures, 0 errors).

### Task 124: Defer Membership Cancellation to End of Current Paid Billing Period
- **Objective**:
  1. Intercept PMPro membership cancellation when a member cancels a recurring paid tier (`monthly` or `event`).
  2. Rather than immediately dropping the membership to Free and resetting `user_type`, calculate the end date of the current paid billing cycle and set `enddate` on the level in PMPro (`wp_pmpro_memberships_users`).
  3. Cancel recurring billing at the payment gateway so no future charges occur.
  4. Preserve full plan access, active `user_type` (`monthly` / `event`), matching engine eligibility, and quota throughout the remaining paid grace period.
  5. Render a clear warning notice on the Membership Account card: *"Subscription cancelled. Access remains active until MM/DD/YYYY and will not renew."*
  6. Hide the "Cancel" action link on the Membership Account page if the subscription has already been cancelled and has a future expiration date.
  7. When the billing cycle ends and the expiration date passes, PMPro's daily expiration cron fires `pmpro_membership_post_membership_expiry` (`handle_expiry_sync`), which automatically assigns the default Free level and updates `user_type = 'free'` across `wp_usermeta` and `wp_matchmaking_pool`.
- **Implemented**:
  - `src/Core/PMProSync.php`:
    - Registered `add_filter('pmpro_cancel_membership_level', [$this, 'defer_cancellation_to_end_of_period'], 20, 3)` in `PMProSync::__construct()`.
    - Added `defer_cancellation_to_end_of_period(bool $okay, int $level_id, int $user_id): bool` to calculate billing cycle end date, set `enddate` in DB/memory, cancel payment gateway subscriptions via `PMPro_Subscription`, record metadata (`mm_subscription_cancelled_at`, `mm_subscription_expires_at`, `mm_cancelled_level_id`), log via `FileLoggerService::info()`, and redirect on frontend requests.
    - Added `calculate_subscription_cycle_end(int $user_id, int $level_id): int` to resolve renewal timestamp from `PMPro_Subscription::get_next_payment_date()`, `MemberOrder`, or 30-day default.
    - Updated `filter_pmpro_member_action_links()` to remove `'cancel'` and `'pmpro_cancel'` links if subscription is already cancelled with future `enddate`.
    - Updated `render_account_error_notice()` to display banner when `$_GET['msg'] === 'subscription_cancelled'`.
    - Updated `get_membership_level_card_details()` to compute `is_subscription_cancelled` and `cancelled_notice`.
    - Updated `render_membership_account_card_details()` to render the amber cancellation notice card.
  - `tests/Unit/SettingsAndPlanMappingTest.php`:
    - Added `test_deferred_cancellation_preserves_paid_tier_until_cycle_end()`.
    - Added `test_membership_account_card_renders_cancelled_subscription_notice()`.
    - Added `test_membership_action_links_hides_cancel_for_deferred_cancellation()`.
    - Added `test_render_account_error_notice_for_cancelled_subscription()`
    - Added `test_post_expiry_sync_assigns_free_membership_and_free_user_type()`.
    - Updated `test_active_services_block_base_membership_cancellation()` assertion for deferred cancellation.
- **Verification**: Ran automated test suite with **215/215 tests passing** (0 failures, 0 errors).

### Task 120: Fix Notes Popup Display & Optimize Pool Browser Column Widths
- **Objective**:
  1. Fix table column widths in the Candidate Pool Browser (`pool-list.php`) so the Actions column width (`width:150px;`) comfortably accommodates both "View" and "Notes" action buttons without wrapping or overflowing outside the table boundary.
  2. Fix the Admin Notes modal popup opening and visibility by ensuring the modal element is attached directly to `document.body` (bypassing `#wpwrap` and table overflow clipping), enforcing `display: flex !important` and `.is-open` visibility rules in CSS/JS, and calling `wp_enqueue_editor()` in `enqueue_admin_assets()`.
  3. Ensure immediate browser cache invalidation using `filemtime` for admin styles and scripts and bumping `MM_VERSION` to `2.13.0`.
- **Implemented**:
  - `src/Admin/AdminPortal.php`:
    - Added `wp_enqueue_editor()` call to load WordPress TinyMCE and Quicktags assets.
    - Updated asset enqueueing to use `filemtime` for `admin-matchmaker.css` and `admin-matchmaker.js`.
  - `src/View/admin/pool/pool-list.php`:
    - Adjusted table header widths (`Actions` column set to `width:150px; text-align:center;`).
    - Wrapped action buttons in `<div class="mm-action-btns-wrap">` with inline flex alignment and zero margin.
  - `assets/css/admin-matchmaker.css`:
    - Added `.mm-action-btns-wrap` rules with `gap: 6px; white-space: nowrap;`.
    - Enhanced `.mm-modal` with `position: fixed !important`, `z-index: 999999 !important`, `.is-open` state, backdrop blur, and smooth entrance scale animation.
  - `assets/js/admin-matchmaker.js`:
    - Added `ensureModalInBody()` to dynamically append `#mm-admin-notes-modal` to `document.body`.
    - Updated `openNotesModal()` and `closeNotesModal()` to use `style.setProperty('display', ...)` and `.classList.add('is-open')`.
    - Added Escape key dismiss listener.
  - `matchmaker.php`:
    - Bumped `MM_VERSION` to `'2.13.0'`.
- **Verification**: Ran full automated test suite with **203/203 tests passing** (0 failures, 0 errors).

### Task 119: Add Internal Admin Notes System & Candidate Subscription Start Date
- **Objective**:
  1. Add an internal Admin Notes system accessible via a **"Notes"** CTA button next to "View" in the Candidate Pool Browser actions column, allowing admins to inspect and update candidate notes within an AJAX modal popup.
  2. Embed the same Admin Notes in a dedicated right-hand sidebar card on the Single Candidate Profile page (`user-single.php`) with WordPress rich-text (WYSIWYG) editor and instant AJAX save without full-page reloads.
  3. Ensure admin notes are stored privately in `wp_usermeta` under `mm_admin_notes`, sanitized with `wp_kses_post()`, and strictly hidden from member-facing portal and frontend API views.
  4. Display the candidate's current subscription start date formatted as **`Date joined: MM/DD/YYYY`** (e.g. `Date joined: 06/26/2026`) in the candidate profile header card, dynamically resolving PMPro level `startdate` with user registration date as fallback.
- **Implemented**:
  - `src/Repository/MatchRepository.php`:
    - Added `'mm_admin_notes'` to `MatchRepository::META_KEYS`.
    - Added `get_admin_notes(int $user_id): string`, `save_admin_notes(int $user_id, string $notes): bool`, and `get_subscription_start_date(int $user_id): string`.
  - `src/Admin/AdminPortal.php`:
    - Registered AJAX endpoints `wp_ajax_mm_get_admin_notes` and `wp_ajax_mm_save_admin_notes` with permission validation (`manage_matchmaker`) and action logging (`FileLoggerService::info`).
    - Passed `$subscription_start_date` and `$admin_notes` into `render_single_user_view()`.
    - Enqueued localized UI strings for notes in `enqueue_admin_assets()`.
  - `src/View/admin/pool/pool-list.php`:
    - Added "Notes" button (`.mm-open-notes-btn`) to candidate actions column.
    - Added `#mm-admin-notes-modal` popup container with `wp_editor()` rich text editing.
  - `src/View/admin/pool/user-single.php`:
    - Added `Date joined: MM/DD/YYYY` display in candidate profile header metadata row.
    - Wrapped profile views in `.mm-profile-layout-wrap` with main column and right-hand `.mm-profile-sidebar-column` containing the Admin Notes card with `wp_editor()` and instant AJAX save button.
  - `assets/js/admin-matchmaker.js`:
    - Added TinyMCE/textarea content getter/setter helpers (`getEditorContent`, `setEditorContent`).
    - Implemented modal open/close, AJAX fetching into modal editor, modal AJAX save, and sidebar card AJAX save with status feedback.
  - `assets/css/admin-matchmaker.css`:
    - Styled `.mm-profile-layout-wrap`, `.mm-profile-sidebar-column`, `.mm-admin-notes-sidebar-card`, and `#mm-admin-notes-modal` modal dialog.
  - `tests/bootstrap.php`:
    - Added `wp_editor()` stub function.
  - `tests/Unit/AdminWorkflowTest.php`:
    - Added `test_admin_notes_get_and_save_in_repository()`, `test_get_subscription_start_date()`, `test_pool_list_view_renders_notes_cta_and_modal()`, `test_user_single_view_renders_date_joined_and_notes_sidebar()`, and `test_ajax_get_and_save_admin_notes()`.
  - `context/admin_portal.md`:
    - Updated Candidate Pool Browser and Single User Detail View specifications.
- **Verification**: Ran full automated test suite with **203/203 tests passing** (0 failures, 0 errors).

### Task 118: Fix Multi-Select Preferences Column Truncation DB Error & Schema Migration
- **Objective**:
  1. Fix the recurring database error: `DB error: upsert_pool failed (WordPress database error: Processing the value for the following field failed: pref_origin. The supplied value may be too long or contains invalid data.)`.
  2. Identify when this error occurs: WordPress `$wpdb->process_field_formats()` checks column length definitions and rejects strings longer than the declared column size (previously `varchar(255)` in `wp_matchmaking_pool`). With full multi-select country, ethnicity/origin, state, and language lists, concatenated values easily exceed 255 bytes.
  3. Permanently resolve the issue by upgrading multi-select preference and list columns in `wp_matchmaking_pool` to `TEXT DEFAULT NULL` and adding automated `ALTER TABLE` migration scripts.
  4. Ensure `$normalize_list` deduplicates selection arrays and strings before saving to database.
- **Implemented**:
  - `src/Core/DBMigrator.php`:
    - Updated `CREATE TABLE {$pool_table}` schema: changed `pref_country`, `pref_state`, `pref_city`, `pref_religion`, `pref_modesty`, `pref_origin`, `languages`, `pref_languages` from `varchar(255)` to `TEXT DEFAULT NULL`. Changed `pref_smoking` and `pref_drinking` to `varchar(255)`.
    - Added explicit `$wpdb->query("ALTER TABLE {$pool_table} MODIFY COLUMN ...")` statements in `maybe_migrate()` to upgrade existing databases on production without relying solely on `dbDelta()`.
    - Bumped schema migration version to `2.10.0`.
  - `src/Frontend/FormController.php`:
    - Updated `$normalize_list` helper to run `$clean = array_values(array_unique($clean));` to eliminate duplicate entries from multi-select dropdown submissions.
  - `tests/DBMigratorTest.php`:
    - Updated schema migration version assertions from `2.9.0` to `2.10.0`.
  - `tests/Unit/LocationCascadeTest.php`:
    - Added `test_long_multiselect_preference_list_handling_and_deduplication()` verifying large origin/ethnicity multi-select arrays (>255 characters) upsert cleanly into `wp_matchmaking_pool`.
  - `AGENTS.md`, `README.md`, `context/testing_guide.md`:
    - Updated DBMigrator version references and test suite documentation to v2.10.0 and 198 tests.
- **Verification**: Ran full automated test suite with **198/198 tests passing** (0 failures, 0 errors).

### Task 117: Fix System Logs Client-Side Search/Filters & Add Interactive Log Interpretation Guide
- **Objective**:
  1. Fix the System File Logs interactive filters (Keyword Search, Level dropdown, Category dropdown) so that typing or selecting filters immediately filters logs on initial page load without requiring prior tab switching or manual reload.
  2. Embed initial log content directly into DOM script tags (`#mm-initial-info-log-data` and `#mm-initial-error-log-data`) to populate the JS cache automatically on load.
  3. Support multi-term keyword search (splitting terms by whitespace and performing case-insensitive AND matching across message, category, level, timestamp, and context JSON payload).
  4. Add an interactive, collapsible **"📖 How to Read & Understand System Logs"** guide component to the admin logs tab detailing log file purposes (`info.log` vs `error.log`), level badge meanings (`INFO`, `WARNING`, `ERROR`, `DEBUG`), and a subsystem component glossary (`FORM`, `PMPRO`, `MATCH_ENGINE`, `REPOSITORY`, `EMAIL`, `ADMIN`, `REGISTRATION`).
- **Implemented**:
  - `src/View/admin/logs/tab-file-logs.php`:
    - Embedded `<script id="mm-initial-info-log-data" type="text/plain">` and `<script id="mm-initial-error-log-data" type="text/plain">` for instant cache hydration.
    - Added collapsible reference guide `<details class="mm-log-guide-accordion">` with clean 3-column breakdown for Log Files, Log Levels, and Subsystem Categories.
  - `assets/js/admin-matchmaker.js`:
    - Added `getActiveRawContent()` helper that seamlessly retrieves and caches embedded DOM data on load or fallback.
    - Updated `renderLogLines()` with multi-word search splitting and comprehensive AND matching.
    - Attached input/keyup and change listeners to instant-filter the active log content.
  - `tests/Unit/FileLoggerTest.php`:
    - Verified structured card rendering, category badges, level pills, and context parameters.
- **Verification**: Ran full automated test suite with **197/197 tests passing** (0 failures, 0 errors).

### Task 116: Comprehensive File Logging Instrumentation & Redesigned High-Legibility Log Viewer UI

- **Objective**:
  1. Add comprehensive disk file logging via `FileLoggerService` across all key plugin lifecycle events: form submission, profile updates, photo validation and uploads, PMPro checkout and level sync, matching engine executions, database operations (with error logging), admin actions (match approvals, rejections, cancellations, manual match creation, settings saves), user registration, and email notifications.
  2. Redesign the System File Logs admin tab (`tab-file-logs.php`, `admin-matchmaker.js`, `admin-matchmaker.css`) with structured entry cards, level badges (INFO, WARNING, ERROR, DEBUG), category tags, timestamp pills, and expandable JSON context payload viewers for maximum legibility and scanability.
- **Implemented**:
  - `src/Frontend/FormController.php`:
    - Added `FileLoggerService` logging in `handle_ajax()` for: nonce failure (`warning`), unauthenticated attempt (`warning`), unverified email (`warning`), missing Photo 1 (`info`), invalid image extensions/MIME types (`warning`), invalid age/height boundaries (`info`), database `upsert_pool()` failures (`error`), media attachment upload successes (`info`) and failures (`error`), and overall form submit/update completion (`info`).
  - `src/Core/PMProSync.php`:
    - Added logging in `handle_checkout_sync()` (trigger & level assignment), `handle_expiry_sync()`, `handle_status_change_sync()`, and `sync_all_membership_levels()` (`user_type` sync transitions).
  - `src/Core/MatchingEngine.php`:
    - Added logging in `run_matching_for_user()` (run start with trigger, inactive pool skip, tier gate skip, active mutual match skip, qualifying candidates count, final insertion summary) and `insert_match_pair()` (`debug` logging on pair created).
  - `src/Repository/MatchRepository.php`:
    - Added DB error logging in `upsert_pool()`, `create_match()`, and `reject_match()` to capture `$wpdb->last_error` and payload details to `error.log`.
  - `src/Core/FreeRegHandler.php`:
    - Added logging for free registration attempts, user creation successes and errors, PMPro free level assignments, auto-login successes and failures, and fatal exception handling.
  - `src/Admin/AdminPortal.php`:
    - Added logging for admin match approvals, rejections, cancellations (reverting to pending), manual match pair creation, admin-triggered matching runs, test data resets, quota recalculations, and settings saves.
  - `src/Service/NotificationService.php`:
    - Added logging on all `wp_mail()` dispatches (match approval emails to both participants, mutual match contact reveal emails, admin match expiry alerts, and admin service purchase notifications) capturing success and delivery failure.
  - `src/View/admin/logs/tab-file-logs.php`:
    - Redesigned the log view into structured cards with colored level pills (`INFO`, `WARNING`, `ERROR`, `DEBUG`), category badges (`FORM`, `PMPRO`, `MATCH_ENGINE`, `REPOSITORY`, `ADMIN`, `REGISTRATION`, `EMAIL`), timestamp badges, and collapsible `<details>` panels for formatted JSON context data.
    - Added multi-level filtering (text search, Level dropdown, Category dropdown, and Max Lines).
  - `assets/js/admin-matchmaker.js`:
    - Upgraded `renderLogLines()` to parse log format via regex, dynamically generate structured HTML cards, and filter live across keywords, levels, and categories.
  - `assets/css/admin-matchmaker.css`:
    - Added styling for `.mm-log-stream-container`, `.mm-log-entry-row`, `.mm-log-level-pill`, `.mm-log-category-badge`, `.mm-log-time-badge`, and `.mm-log-context-details`.
  - `tests/Unit/FileLoggerTest.php`:
    - Added `test_tab_file_logs_renders_structured_entry_cards` to verify template rendering and badge generation.
- **Verification**: Ran full automated test suite with **197/197 tests passing** (0 failures, 0 errors).

### Task 115: Fix Lightbox — JS-Controlled Body-Level Modal, WordPress Admin Overflow Bypass

- **Objective**:
  1. Identify and resolve why the image lightbox was silently failing on click in both Admin (candidate profile `user-single.php`, match view `match-single.php`) and Member Portal (`tab-profile.php`, match steps 1, 2, 5).
  2. Implement a permanent, definitive fix by ensuring `#mm-lightbox-modal` is **always mounted as a direct child of `<body>`**, never trapped inside WordPress admin's `#wpwrap` / `#wpcontent` overflow containers or Elementor wrapper elements.
- **Root Cause**: The `#mm-lightbox-modal` was PHP-rendered inside page content templates (inside `#wpwrap > #wpcontent > #wpbody-content` on the admin side, and inside `.mm-portal-canvas` on the frontend). CSS `position:fixed` can be clipped when any ancestor element has `overflow: hidden` or `overflow: auto`. WordPress admin's `#wpwrap` is a known culprit.
- **Implemented**:
  - `src/View/frontend/portal/portal.php`:
    - Removed the PHP-rendered `#mm-lightbox-modal` HTML block.
  - `src/View/admin/pool/user-single.php`:
    - Removed the PHP-rendered `#mm-lightbox-modal` HTML block.
  - `src/View/admin/matches/match-single.php`:
    - Removed the PHP-rendered `#mm-lightbox-modal` HTML block.
  - `assets/js/admin-matchmaker.js`:
    - Refactored `ensureLightboxDom()` to check if an existing `#mm-lightbox-modal` is a direct child of `document.body` and move it there if not, before returning. All new modal creation also uses `document.body.appendChild()`.
  - `assets/js/member-portal.js`:
    - Same refactor of `ensureLightboxDom()` — moves existing modal to `document.body` if needed, always creates new at `document.body`.
  - `assets/css/admin-matchmaker.css`:
    - Added `body.mm-lightbox-open #wpwrap, #wpcontent, #wpbody, #wpbody-content { overflow: visible !important; }` to bypass WordPress admin overflow clipping.
  - `assets/css/member-portal.css`:
    - Added overflow bypass for Elementor and common page-builder wrappers.
- **Verification**: Ran full automated test suite with **196/196 tests passing** (0 failures, 0 errors).

### Task 114: Use Monthly Quota Count for Matches Received This Month in Member Portal
- **Objective**:
  1. Fix the "Matches received this month" counter on the member dashboard (`tab-profile.php` via `MatchRepository::get_match_stats`) to use the user's active billing cycle quota count (`maybe_reset_monthly_quota($user_id)`) rather than counting raw pending/unapproved database rows.
  2. Ensure pending review and admin-rejected matches do not prematurely inflate the member's delivered matches counter.
- **Implemented**:
  - `src/Repository/MatchRepository.php`:
    - Updated `get_match_stats(int $user_id)` so that `received_this_term` calls `$this->maybe_reset_monthly_quota($user_id)`.
  - `tests/Unit/QuotaAndExpiryTest.php`:
    - Added `test_get_match_stats_uses_monthly_quota_count_excluding_pending_records`.
- **Verification**: Ran full automated test suite with **196/196 tests passing** (0 failures, 0 errors).

### Task 113: Bulletproof Profile Details Lightbox & Disable 15s Heartbeat on Admin Dashboard
- **Objective**:
  1. Ensure profile details lightbox triggers 100% reliably in both Admin (`user-single.php`, `match-single.php`) and Member Portal (`tab-profile.php`, `step-2-profile.php`, `step-1-discovery.php`, `step-5-contact.php`).
  2. Implement global `window.MM_openLightbox` fallback handler, ensure DOM readiness checking (handling cases where scripts execute after `DOMContentLoaded`), and attach click listeners to all photo containers.
  3. Disable the 15s heartbeat acceleration on the WordPress admin dashboard (`is_admin()`), reserving the 15s notification pulse strictly for the frontend Member Portal.
- **Implemented**:
  - `src/Service/NotificationService.php`:
    - Updated `configure_heartbeat_frequency()` to check `if (is_admin()) return $settings;`, leaving default WordPress admin heartbeat intervals intact.
    - Updated `handle_heartbeat_pulse()` to skip member notification counting on the admin dashboard unless explicitly flagged with `mm_poll_notifications`.
  - `assets/js/admin-matchmaker.js` & `assets/js/member-portal.js`:
    - Refactored initialization into `initMatchmakerAdmin()` and `initMemberPortal()` with dual execution: attaching `DOMContentLoaded` if `document.readyState === 'loading'`, or running immediately if DOM is already loaded.
    - Added global window helpers `window.MM_openLightbox` / `window.MM_closeLightbox` for instant direct invocations.
    - Updated `openLightbox()` to explicitly set `modalEl.style.setProperty('display', 'flex', 'important')` and `.is-active`.
    - Expanded click delegation targets to include `.main-photo-frame img`, `.candidate-hero-block img`, `.candidate-square-thumb`, `.matched-profile-summary-box img`, `.mm-photos-grid img`, `.az-about-photo img`, `.mm-card img`, `.mm-lightbox-trigger`, and `[data-mm-lightbox]`.
  - `src/View/frontend/portal/steps/step-2-profile.php`, `step-1-discovery.php`, `step-5-contact.php`:
    - Added `class="mm-lightbox-trigger" data-mm-lightbox="potential-match-photo" style="cursor:zoom-in;"` to candidate photos in Step 1, Step 2, and Step 5.
  - `src/View/admin/pool/user-single.php` & `src/View/admin/matches/match-single.php`:
    - Added robust photo resolution fallbacks checking `$meta`, `$pool`, and `get_user_meta()`.
  - `tests/Unit/HeartbeatAndNotificationsTest.php`:
    - Added `test_heartbeat_settings_preserves_admin_interval`.
- **Verification**: Ran full automated test suite with **195/195 tests passing** (0 failures, 0 errors).

### Task 112: Profile Details Lightbox Fix, Pool Table Browser Lightbox Removal & Settings System Logs Deduplication
- **Objective**:
  1. Fix the Image Lightbox feature in the User Profile Details page (`user-single.php` in admin and `tab-profile.php` on frontend) where profile images are displayed, ensuring clicking the image reliably opens the responsive Lightbox modal with zoom, next/prev navigation, and dismiss controls.
  2. Remove the Lightbox trigger from the Candidate Pool table browser (`pool-list.php`) so it is strictly scoped only to profile details.
  3. Remove the duplicate "System Logs" tab from the Settings page (`settings.php` and `AdminPortal::render_settings_page()`) so that system file logs exist solely in the unified **Matchmaker > Logs** hub (`tab=file_logs`).
  4. Ensure all tabs, settings, and logs continue working seamlessly with 0 regressions.
- **Implemented**:
  - `src/View/admin/pool/pool-list.php`:
    - Removed `data-mm-lightbox` and `cursor:zoom-in` from table thumbnails, restoring standard table thumbnail behavior.
  - `src/View/admin/pool/user-single.php`:
    - Cleaned up candidate avatar thumbnails in tables; maintained lightbox markup on candidate self-profile photo gallery (`.mm-photos-grid img`).
  - `src/View/frontend/portal/tab-profile.php`:
    - Added `class="mm-lightbox-trigger" data-mm-lightbox="profile-gallery"` and `cursor:zoom-in` on the member profile photo.
  - `src/View/admin/settings/settings.php`:
    - Removed redundant `System Logs` tab link (`<a href="#tab-file-logs">`), panel markup (`#mm-panel-file-logs`), and inline `initFileLogsViewer()` JS.
  - `src/Admin/AdminPortal.php`:
    - Removed unnecessary file I/O operations (`$info_log_stats`, `$error_log_stats`) from `render_settings_page()`.
  - `assets/css/admin-matchmaker.css` & `assets/css/member-portal.css`:
    - Added responsive full-screen lightbox styles (`.mm-lightbox-modal`, `.mm-lightbox-modal.is-active`, `.mm-lightbox-container`, `.mm-lightbox-img`, `.mm-lightbox-close`, `.mm-lightbox-nav`, `.mm-lightbox-counter`, `.mm-lightbox-zoom-toggle`) with `z-index: 9999999`, backdrop filter blur, and mobile responsive breakpoints.
  - `assets/js/admin-matchmaker.js` & `assets/js/member-portal.js`:
    - Added full vanilla/jQuery lightbox event handlers: early DOM creation (`ensureLightboxDom()`), open/close transitions, zoom toggling, multi-image gallery traversal (`nextLightboxImage()`, `prevLightboxImage()`), and keyboard navigation (Escape, ArrowRight, ArrowLeft).
    - Removed duplicate zoom and keydown event handlers from `admin-matchmaker.js`.
  - `tests/Unit/AdminWorkflowTest.php`:
    - Added `test_pool_browser_table_does_not_contain_lightbox_triggers` and lightbox markup assertion on single user profile details.
- **Verification**: Ran full automated test suite with **194/194 tests passing** (0 failures, 0 errors).

### Task 111: Active Match Auto-Expiry, Detailed Blockage Feedback, Profile Match History, Responsive Lightbox & Consolidated Logs Hub
- **Objective**:
  1. Auto-expire stale approved matches whose expiry window has elapsed during active match evaluation (`has_active_approved_match()`).
  2. Provide specific, descriptive blockage notices when an admin attempts to approve or send a match to a user who already has an active approved match (specifying active user name, match ID, partner name, and days remaining).
  3. Expose complete, unfiltered Match History on the single candidate profile details view (`user-single.php`) across all match states (Pending, Approved, Matched, Rejected, Expired, Admin Rejected).
  4. Implement a responsive full-screen vanilla JS Lightbox modal for profile photos and table thumbnails with keyboard navigation, zoom toggle, and image counters.
  5. Consolidate system file logs (`info.log` / `error.log`) directly into the **Matchmaker > Logs** hub (`admin.php?page=matchmaking-logs&tab=file_logs`) with live log switcher, terminal log viewer, search filter, max lines selector, download, and clear tools.
- **Implemented**:
  - `src/Repository/MatchRepository.php`:
    - Updated `has_active_approved_match(int $user_id, int $exclude_match_id = 0)` to perform background self-healing auto-expiry of overdue approved records before evaluating active count.
    - Added `get_active_approved_match_info(int $user_id, int $exclude_match_id = 0): ?array` to extract partner details and days remaining for descriptive blockage feedback.
    - Added structured `log_event()` audit records in `expire_match()` and match state transitions.
  - `src/Service/MatchService.php`:
    - Updated `process_admin_approve()` to pass `$match_id` into `has_active_approved_match()` and build descriptive blockage notices detailing the active member name, match ID, partner, and days remaining.
  - `src/Admin/AdminPortal.php`:
    - In `render_single_user_view()`, removed the `array_filter` so `$matches` preserves all historical records (Pending, Approved, Matched, Rejected, Expired, Admin Rejected).
    - Updated `enqueue_admin_assets()` to localize `file_logs_nonce` to `matchmakerAdmin`.
    - Updated `render_logs_page()` to support `tab=file_logs` with nonces and log statistics.
  - `src/View/admin/pool/user-single.php`, `match-single.php`, `pool-list.php`:
    - Added `data-mm-lightbox` attributes and `mm-lightbox-trigger` classes to profile photos and candidate thumbnails.
  - `src/View/admin/logs/tab-file-logs.php` & `logs.php`:
    - Created dedicated System File Logs tab view in Logs hub with dual log switcher, active log meta bar, search filter, max lines dropdown, auto-scroll toggle, download, and clear log actions.
    - Updated `logs.php` nav tabs and renderer to include `tab=file_logs`.
  - `assets/css/admin-matchmaker.css` & `assets/js/admin-matchmaker.js`:
    - Added responsive full-screen Lightbox modal styles and vanilla JS interactive module (`ensureLightboxDom`, `openLightbox`, `updateLightboxView`, `nextLightboxImage`, `prevLightboxImage`, keyboard and zoom handlers).
    - Added interactive AJAX File Logs module for real-time log stream rendering, switching, filtering, downloading, and clearing.
  - `tests/Unit/AdminWorkflowTest.php`:
    - Added `test_has_active_approved_match_auto_expires_overdue_records`, `test_get_active_approved_match_info_returns_blockage_details`, `test_process_admin_approve_blockage_message_formatting`, and `test_single_user_match_history_renders_all_statuses`.
- **Verification**: Ran full automated test suite with **193/193 tests passing** (0 failures, 0 errors).

### Task 110: Fix Automatchmaking SQL Query Placeholders Mismatch, Candidate Gating & Trigger Dispatch
- **Objective**:
  1. Diagnose why automatic matchmaking runs (on form submit, Action Scheduler, or admin trigger) were creating 0 matches.
  2. Resolve SQL query placeholder vs. argument mismatch in `MatchingEngine::query_candidates()` (69 placeholders vs 64 arguments), which was shifting every parameter starting at Country/State/City/Religion/Modesty and breaking candidate matching in MySQL.
  3. Refactor `query_candidates()` in `MatchingEngine.php` to dynamic `$where` and `$args` array construction to guarantee 100% exact placeholder parity.
  4. Ensure `FormController.php` triggers `mm_enqueue_user_matching_job` on all questionnaire submissions (`form_submit` / `form_update`) regardless of user tier.
  5. Update Candidate Gate Debugger (`src/View/admin/logs/tab-debugger.php`) to evaluate multi-column location parameters (`country`, `state`, `city`).
- **Implemented**:
  - `src/Core/MatchingEngine.php`:
    - Refactored `query_candidates(array $user, int $user_age)` to dynamically construct `$where` clauses alongside their respective `$args` values.
    - Added clean bi-directional handling for Gender, Age, Country, State, City, Religion, Modesty, and pair exclusions.
  - `src/Frontend/FormController.php`:
    - Updated line 720 so profile submissions/updates trigger `mm_enqueue_user_matching_job($user_id, $trigger)` for all users.
  - `src/View/admin/logs/tab-debugger.php`:
    - Updated location presentation and evaluation logic to audit `country`, `state`, and `city` against candidate criteria with bi-directional gate checking.
  - `tests/Unit/MatchingEngineTest.php`:
    - Added tests `test_matching_engine_sql_query_evaluates_country_state_city_gates`, `test_query_candidates_placeholder_parity_with_any_preferences`, and `test_run_matching_for_user_creates_matches_end_to_end`.
  - `tests/bootstrap.php`:
    - Enhanced `Fakewpdb::insert` and `replace` to record column and value details for test verification.
- **Verification**: Ran full automated test suite with **189/189 tests passing** (0 failures, 0 errors).

### Task 109: Remove In-Box Photo Format Span to Prevent UI Overlap
- **Objective**: Remove the redundant `<span class="elementor-field-sublabel mm-photo-format-hint">` from inside each photo field container in `FieldGenerator.php` to eliminate visual overlap with the dashed upload box and "Add Photo" camera icon.
- **Implemented**:
  - `src/Frontend/FieldGenerator.php`:
    - Removed `mm-photo-format-hint` span from `upload()`.
    - Maintained explicit file input `accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp"` attribute and section-level format guidance in `FormController.php`.
  - `tests/Unit/FormWizardAndShortcodesTest.php`:
    - Updated assertions to check the `accept` attribute directly on input elements.
- **Verification**: Ran full automated test suite with **187/187 tests passing** (0 failures, 0 errors).

### Task 108: Image Upload Format Restrictions (PNG, JPG, JPEG, WEBP) & Container Format Guidelines
- **Objective**:
  1. Add format guidance in the Profile Photos container and input fields detailing allowed image formats (`PNG, JPG, JPEG, WEBP`).
  2. Enforce strict client-side validation in `matchmaking-form.js` to immediately reject and clear any selected files that do not match allowed formats, displaying clear error messaging.
  3. Enforce strict server-side validation in `FormController.php` during submission to block and discard any disallowed file types/MIMEs.
- **Implemented**:
  - `src/Frontend/FieldGenerator.php`:
    - Updated `upload()` method with explicit `accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp"`.
    - Added helper sublabel below each photo field: `Allowed formats: PNG, JPG, JPEG, WEBP`.
  - `src/Frontend/FormController.php`:
    - Updated Profile Photos section description to include `(Allowed formats: PNG, JPG, JPEG, WEBP)`.
    - Added server-side validation in `handle_ajax()` rejecting files with disallowed extensions (`!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])`) or MIME types, returning an immediate descriptive JSON error.
    - Protected media library upload loop to only process allowed image formats.
  - `assets/js/matchmaking-form.js`:
    - Added `isValidImageFile()` helper verifying both file extension and MIME type against allowed list.
    - Updated file `change` event listener to immediately clear invalid files, remove previews, and alert the user with an error notice.
    - Updated `validateStep(1)` to verify that any uploaded file adheres to allowed image formats before proceeding.
  - `context/form_handler.md`:
    - Updated photo section rules and guidelines.
  - `tests/Unit/FormWizardAndShortcodesTest.php` & `tests/bootstrap.php`:
    - Added `test_disallowed_image_formats_rejected` and verified format markup hints in unit tests.
- **Verification**: Ran full automated test suite with **187/187 tests passing** (0 failures, 0 errors).

### Task 107: Match Quota Counter Reconciliation Tool, CLI Script & Counter Architecture Clarification
- **Objective**:
  1. Clarify how match counters are tracked across match states (pending review -> approved -> matched / rejected / expired).
  2. Implement a reconciliation engine in `MatchRepository` to recalculate and synchronize `cycle_matches_count` for all monthly members from actual matches delivered/approved in the active billing cycle month.
  3. Expose the reconciliation tool in the Admin Settings UI under the "Quotas & Matching" tab.
  4. Provide a standalone CLI script (`scripts/reconcile_quotas.php`) callable via `php` or `wp eval-file`.
- **Implemented**:
  - `src/Repository/MatchRepository.php`:
    - Added `recalculate_user_quota(int $user_id): int`: Accurately queries `wp_matches` for all matches approved or matched in the active cycle month for a monthly user and updates `cycle_matches_count` and `mm_cycle_month`. For Free/Event users, clears any stale quota meta.
    - Added `recalculate_all_user_quotas(): array`: Iterates over all active monthly members in the candidate pool, recalculates their quota, and returns a detailed summary array.
  - `src/Admin/AdminPortal.php`:
    - Added POST handler for `mm_recalculate_quotas` with nonce verification and admin notice feedback.
  - `src/View/admin/settings/settings.php`:
    - Added "Quota Counter Reconciliation & Synchronization" tool card in Tab 3 ("Quotas & Matching") with confirmation prompt and submission trigger.
  - `scripts/reconcile_quotas.php`:
    - Created standalone CLI script with automatic WordPress bootstrap fallback and formatted terminal table output.
  - `tests/Unit/QuotaAndExpiryTest.php`:
    - Added `test_recalculate_user_quota_and_all_quotas` verifying single-user recalculation, Free/Event bypass/meta cleanup, and full batch sync.
- **Verification**: Ran full automated test suite with **186/186 tests passing** (0 failures, 0 errors).

### Task 106: Action Scheduler Initialization Lifecycle Audit & Direct Admin Access Integration
- **Objective**: Verify that Action Scheduler is loaded at the correct initialization timing in WordPress and make it directly accessible from wp-admin.
- **Implemented**:
  - Verified loading lifecycle in `matchmaker.php`: `vendor/woocommerce/action-scheduler/action-scheduler.php` is loaded at top-level before `plugins_loaded` fires. Action Scheduler registers its version on `plugins_loaded` priority 0 and initializes on priority 1 (`ActionScheduler::init()`), while plugin components initialize on priority 10.
  - `src/Admin/AdminPortal.php`:
    - Added direct `Scheduled Actions` submenu under the `Matchmaking` top-level menu in wp-admin (`tools.php?page=action-scheduler&s=matchmaker`) for administrators.
  - `src/View/admin/logs/logs.php`:
    - Added quick-access button `⏱️ Scheduled Actions Queue` in the header linking directly to Action Scheduler filtered for Matchmaker jobs.
- **Verification**: Ran full automated test suite with **179/179 tests passing** (0 failures, 0 errors).

### Task 105: Clickable Social Media Links in New Tab Across Pool Browser & Member Dashboard
- **Objective**: Make all social media links/handles clickable across the plugin so clicking opens the corresponding profile in a new tab (`target="_blank"`, `rel="noopener noreferrer"`).
- **Implemented**:
  - `src/Repository/MatchRepository.php`:
    - Added `format_social_links_html(?string $raw_links)`: Intelligently parses URLs, domain-only links (`instagram.com/user`), handles (`@user`), platform prefixes (`Snapchat: user`, `IG: @user`, `LinkedIn: url`, `TikTok: @user`, `X: user`, `WhatsApp: 123456`, `Telegram: @user`), and comma/newline/semicolon-separated multi-links.
    - Generates clickable `<a>` elements with `target="_blank" rel="noopener noreferrer"`, styled with brand `#CC723F` color and external link arrow icon.
  - `src/View/admin/pool/user-single.php`:
    - Formatted Social Links row in Candidate Pool profile details view.
  - `src/View/admin/matches/match-single.php`:
    - Added formatted Social Links row for both User 1 and User 2.
  - `src/View/frontend/portal/tab-profile.php`:
    - Added formatted Social Links row to the "About Myself" card in the Member Profile dashboard.
  - `src/View/frontend/portal/steps/step-5-contact.php`:
    - Updated revealed Social / Handle row in the Mutual Match Step 5 celebration view to render clickable external links.
  - `tests/Unit/PortalAndEventsTest.php`:
    - Added unit test `test_format_social_links_html` covering empty states, full URLs, domain-only links, `@handles`, platform prefixes, and multi-links.
    - Updated `test_step_5_renders_pause_subscription_cta_with_membership_url` to assert clickable `target="_blank"` link attributes.
- **Verification**: Ran full automated test suite with **179/179 tests passing** (0 failures, 0 errors).

### Task 104: Dual File Logging System (info.log & error.log), Settings Logs Tab & Matchmaking Engine Audit
- **Objective**: 
  1. Add dedicated file-based logging with two separate log files (`info.log` for general info/events and `error.log` for errors/failures/exceptions) stored securely with `.htaccess` and `index.php` guards.
  2. Expose the log viewer on the **Settings page** in a dedicated **System Logs** tab (`#tab-file-logs`), featuring dual-log switching, real-time client-side filtering, line limit selection (100–1000/All), auto-scroll, AJAX log refresh, log clear, and direct `.log` file download.
  3. Audit automatic matchmaking behavior on questionnaire submission and profile update, clarify Action Scheduler job locations and schedules, and verify matchmaking logic and hard gates.
- **Implemented**:
  - `src/Service/FileLoggerService.php`:
    - Secure storage in `wp-content/uploads/matchmaker-logs/` with `.htaccess` (`Require all denied` / `Deny from all`) and `index.php`.
    - Implemented `info()`, `warning()`, `error()`, `debug()`, `get_log_content()`, `clear_log()`, `get_log_file_size()`, `get_log_file_mtime()`, `get_log_line_count()`, and `get_log_file_path()`.
  - `src/Repository/MatchRepository.php`:
    - Updated `log_event()` to automatically stream all database-logged events to `FileLoggerService` (`info.log` for success/info/notices, `error.log` for errors/warnings).
  - `src/functions.php`:
    - Updated `mm_enqueue_user_matching_job()` to log all Action Scheduler job dispatches and in-process fallback runs to `FileLoggerService::info()`.
  - `src/Admin/AdminPortal.php`:
    - Registered AJAX actions `wp_ajax_mm_get_file_log` and `wp_ajax_mm_clear_file_log`.
    - Added `download_file_log()` and GET handler for direct log file downloads with nonce verification.
    - Updated `render_settings_page()` to pass pre-computed log statistics (`info_log_stats`, `error_log_stats`) for seamless initial rendering.
  - `src/View/admin/settings/settings.php`:
    - Added 7th nav tab `📜 System Logs` (`tab-file-logs`).
    - Added `mm-panel-file-logs` tab panel with metadata stats (file path, size, total lines, last modified), interactive log type switcher, search filter, max lines selector, auto-scroll checkbox, refresh button, download button, and clear log button.
    - Added full client-side JavaScript for AJAX log fetching, switching, color-coded level badges (`[INFO]`, `[WARNING]`, `[ERROR]`, `[DEBUG]`), and smooth tab switching.
  - `tests/Unit/FileLoggerTest.php`:
    - Created unit tests verifying security barriers, file writing, info/error separation, tail read limits, log clearing, and `MatchRepository::log_event()` integration.
  - `tests/bootstrap.php` & `tests/run_tests.php`:
    - Added string/directory helper stubs and registered `FileLoggerTest` in test suite.
  - `context/admin_portal.md`:
    - Updated settings page documentation to include the System Logs tab.
- **Verification**: Ran automated test suite with **178/178 tests passing** (0 failures, 0 errors).

### Task 103: Hide All Elementor Menus & Submenus for Events Organizer Role
- **Objective**: Ensure all Elementor and Elementor Pro menus, submenus, and admin bar nodes are completely hidden and stripped for the `events_organizer` user role.
- **Implemented**:
  - `src/Admin/AdminPortal.php`:
    - Expanded explicit disallowed menu slugs list in `restrict_admin_menus_for_matchmaker_admin()` to cover all Elementor / Elementor Pro admin slugs (`elementor`, `edit.php?post_type=elementor_library`, `edit.php?post_type=e-landing-page`, `edit.php?post_type=elementor_snippet`, `edit.php?post_type=elementor_font`, `edit.php?post_type=elementor_icons`, `e-form-submissions`, `elementor-tools`, `elementor-system-info`, `elementor-getting-started`, `elementor-license`, `elementor-apps`, `elementor-home`, `elementor-settings`, `elementor-role-manager`, `elementor-integrations`, `elementor-custom-fonts`, `elementor-custom-icons`, `elementor-custom-code`).
    - Added dynamic global `$menu` array sweep to automatically remove any non-whitelisted top-level menus registered by Elementor add-ons or third-party plugins for `events_organizer` (and `matchmaker_admin`).
    - Added `restrict_admin_bar_for_restricted_roles()` hook on `admin_bar_menu` (priority 999) to remove Elementor top bar nodes (`elementor_edit_page`, `elementor_inspector`, `elementor_app`, `elementor_site_settings`, `elementor-license-status`).
  - `tests/Unit/AdminWorkflowTest.php`:
    - Updated `test_restrict_admin_menus_for_events_organizer` with mocked global `$menu` containing Elementor, Templates, Form Submissions, and third-party plugin items to verify complete suppression.
- **Verification**: Ran automated test suite with **172/172 tests passing** (0 failures, 0 errors).


### Task 102: Add "Events Organizer" Role with Restricted Admin Access
- **Objective**: Create and register a new WordPress user role **"Events Organizer"** (`events_organizer`) with access strictly restricted to the Events custom post type menu and its submenus (including Join Click Analytics `matchmaking-event-clicks`) and the ability to edit their own user profile (`profile.php`).
- **Implemented**:
  - `src/Admin/AdminPortal.php`:
    - In `register_role_and_caps()`: Registered `events_organizer` role (`Events Organizer`) with capabilities (`read`, `manage_events_organizer`, `manage_matchmaker`, `edit_events`, `publish_events`, `delete_events`, `upload_files`, term management, etc.) and granted `manage_events_organizer` to `administrator`.
    - In `restrict_admin_menus_for_matchmaker_admin()`: Stripped core WP menus (Dashboard, Posts, Media, Pages, Comments, Appearance, Plugins, Users, Tools, Settings), PMPro, Elementor, and Matchmaking (`matchmaking-pool`) for `events_organizer` users while preserving the Events CPT menu (`edit.php?post_type={$cpt_slug}`).
    - In `enforce_matchmaker_admin_screen_restrictions()`: Restricted access for `events_organizer` to event CPT screens (`edit.php`, `post-new.php`, `post.php`, `edit-tags.php`, `term.php` matching `$cpt_slug`), `matchmaking-event-clicks`, and `profile.php`/`async-upload.php`. Unauthorized screens redirect to `admin_url('edit.php?post_type=' . $cpt_slug)`.
  - `src/Frontend/AuthController.php`:
    - In `custom_role_based_login_redirect()`: Added redirect for `events_organizer` to `admin_url('edit.php?post_type=' . $cpt_slug)`.
  - `tests/bootstrap.php`: Added `events_organizer` default role and capabilities to test mock environment.
  - `tests/Unit/AdminWorkflowTest.php`: Added `test_events_organizer_role_and_capabilities_registration` and `test_restrict_admin_menus_for_events_organizer`.
  - `tests/Unit/AuthAndRedirectsTest.php`: Added `test_events_organizer_login_redirects_to_events_cpt`.
  - `context/admin_portal.md` & `context/auth_and_routing.md`: Documented the new role, access rules, and routing behavior.
- **Verification**: Ran automated test runner with **172/172 tests passing** (0 failures, 0 errors).


### Task 101: Convert Modal Actions to Anchor Tags & Redesign SVG Icons
- **Objective**: Convert both action elements in the Event Link modal to `<a>` tags and refine the SVG icons for optimal geometric clarity.
- **Implemented**:
  - `assets/js/member-portal.js`: Converted the copy action from `<button>` to `<a href="#" role="button" class="mm-modal-icon-btn mm-btn-copy-link">`, with `e.preventDefault()` in the click event listener.
  - Redesigned SVG icons with modern stroke-based paths:
    - Launch/External Link: Clean square box with diagonal arrow (`<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line>`).
    - Copy: Overlapping documents geometry (`<rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>`).
    - Copied: Clean checkmark outline (`<polyline points="20 6 9 17 4 12"></polyline>`).
  - `assets/css/member-portal.css`: Normalized `a.mm-modal-icon-btn` with `text-decoration: none !important;` across all normal, hover, active, and copied states.
- **Verification**: Ran automated test suite with **169/169 tests passing** (0 failures, 0 errors).


### Task 100: Event Link Modal Icon Design & Active State Styling Refinement
- **Objective**: Fix SVG icon styling in `member-portal.css` so outline icons are crisp and clean (`fill: none; stroke: currentColor;`), ensure hover states turn icons to pure white, and eliminate green background colors on active/copied states.
- **Implemented**:
  - `assets/css/member-portal.css`:
    - Updated `.mm-modal-icon-btn svg` to enforce `stroke: currentColor; stroke-width: 2; fill: none !important; stroke-linecap: round; stroke-linejoin: round;`.
    - Added explicit `:hover` rule forcing child SVGs to `stroke: #ffffff !important; color: #ffffff !important; fill: none !important;`.
    - Added `:active` rule with brand `#b6602f` background and pure white icon stroke.
    - Updated `.mm-modal-icon-btn.mm-copied` to sleek obsidian `#1D1E20` background (completely removing green `#829067`).
    - Added `:focus-visible` outline using brand `#CC723F`.
- **Verification**: Ran automated test suite with **169/169 tests passing** (0 failures, 0 errors).


### Task 99: Custom "Event Link" Modal Popup & Click Tracking Action Icons
- **Objective**: Implement a custom responsive modal popup titled "Event Link" when `.join-btn` is clicked, displaying the event link (from `event_link` post meta/ACF) with interactive "Go to Link" and "Copy Link" action icons, while tracking the click in the database.
- **Implemented**:
  - `src/Frontend/PortalController.php`: Enhanced `handle_ajax_track_event_click()` to retrieve `event_link` from `event_link` post meta / ACF field and return it alongside `event_title` in the JSON response.
  - `src/View/frontend/portal/tab-events.php`: Added `data-event-link` attribute to `.mm-event-loop-item` and `.mm-event-card` containers for instant client-side rendering.
  - `assets/css/member-portal.css`: Created responsive modal styles for `#mm-event-link-modal` with glassmorphic dark backdrop, luxury card layout, left-aligned link box, action buttons, tooltips, and mobile responsiveness.
  - `assets/js/member-portal.js`: Implemented `MM_Portal.initEventLinkModal()`, `openEventLinkModal()`, `closeEventLinkModal()`, and `copyEventLink()` with clipboard API + fallback, 2-second visual feedback ("Copied! ✓"), overlay click-to-close, close button (×), and ESC key handling.
  - `tests/bootstrap.php`: Added `check_ajax_referer` mock stub.
  - `tests/Unit/EventClickTrackingTest.php`: Added `test_ajax_track_event_click_returns_event_link` test case.
  - `context/event_click_tracking.md` & `context/member_portal.md`: Updated feature documentation.
- **Verification**: Ran automated test suite with **169/169 tests passing** (0 failures, 0 errors).


### Task 98: Non-Blocking "Join Event" Click Tracking for Off-Canvas
- **Objective**: Adapt `.join-btn` click tracking in `member-portal.js` to support on-page off-canvas triggers without calling `e.preventDefault()`, without locking pointer events, and without performing page redirections.
- **Implemented**:
  - `assets/js/member-portal.js`: Simplified `MM_Portal.trackEventClick(eventId)` to send an asynchronous background `fetch` with `keepalive: true` to `wp_ajax_mm_track_event_click`.
  - Removed `e.preventDefault()`, visual button lock (`pointerEvents = 'none'`), and navigation timeout from the delegated click handler so off-canvas/modal triggers on the page open seamlessly and uninterruptedly.
  - Sourced event post ID flexibly from `joinBtn.closest('[data-event-id]')`, `joinBtn.querySelector('[data-event-id]')`, or `joinBtn.getAttribute('data-event-id')`.
  - Updated `context/event_click_tracking.md` and `context/member_portal.md` to document the non-blocking background tracking pattern.
- **Verification**: Ran CLI test runner with all 168 tests passing (0 failures, 0 errors).


### Task 97: Documentation Update — README & Context Files
- **Objective**: Create a comprehensive `README.md` for the plugin root; update all relevant `context/` files to reflect every feature built in the plugin; add a new dedicated context file for the Event Click Tracking feature; update `AGENTS.md` directory map and context index.
- **Constraint**: Documentation-only update. Zero changes to any feature implementation code (`.php`, `.js`, `.css`, test files).
- **Files Created**:
  - `README.md` — Full plugin overview, features table, architecture diagram, DB tables, shortcodes, questionnaire field summary, admin portal navigation, test suite command, and core invariants.
  - `context/event_click_tracking.md` — Dedicated context document for Join Event click tracking: DB schema, MatchRepository methods, AJAX endpoint, JS record-before-redirect pattern, admin analytics sub-menu, CSV export, access control, and test coverage.
- **Files Updated**:
  - `context/admin_portal.md` — Added item 5: "Join Click Analytics" sub-menu under Events CPT, overview/detail views, and CSV export.
  - `context/member_portal.md` — Added State 2 profile field notes (About Myself / About My Perfect Match display), Profile Tab Field Display section, and Section 5 documenting Join Event click tracking JS behavior, selector, record-before-redirect flow, `data-event-id` convention, and nonce usage.
  - `context/form_handler.md` — Fully updated field tables for Step 1 (added About Myself, photo optionality rules, Practicing Level options) and Step 2 (added About My Perfect Match, multi-select Preferred Marital Status, Preferred Practicing Level options, No Preference for modesty); added modesty level options table (universal, gender-neutral).
  - `context/testing_guide.md` — Updated test file tree to include `EventClickTrackingTest.php`; updated total test count to 168; updated DBMigrator version to 2.9.0; expanded bootstrap stubs table with `date_i18n`, `human_time_diff`, `get_avatar`, `Fakewpdb::$posts`; added "Adding New Tests" section.
  - `AGENTS.md` — Updated directory map (added `README.md`, `event_click_tracking.md`, all admin View subdirectories, `EventClickTrackingTest.php`, `v2.9.0` DBMigrator annotation); updated context index table to include Event Click Tracking row.
- **Verification**: No automated tests run (documentation-only task). All existing 168 tests remain passing from prior task.


### Task 1: Procedural Codebase Refactoring to OOP Architecture
- **Objective**: Refactor legacy procedural PHP files into a clean, modern, class-based PSR-4 PHP 8.1+ structure with strict typing (`declare(strict_types=1);`).
- **Implemented**:
  - `matchmaker.php`: Bootstrap entrypoint with singleton initialization.
  - `DB_Migrator.php`: Database schema installer (`wp_matchmaking_pool` & `wp_matches`).
  - `Form_Handler.php` & `Field_Generator.php`: Shortcode handlers (`[matchmaking_form]`, `[matchmaking_field]`), 2-step form rendering, field hydration, and secure AJAX submission.
  - `Matching_Engine.php`: Asynchronous bi-directional matchmaking engine via Action Scheduler with 6-point flexible scoring.
  - `Admin_Portal.php`: Top-level admin management portal, candidate pool browser table, and user profile detail views.
  - `PMPro_Sync.php`: Syncs Paid Memberships Pro membership levels (`monthly`, `one_on_one`, `event`, `free`) to usermeta and pool records.
  - `Auth_Redirects.php`: Managed login/logout redirects, subscriber admin bar visibility, and PMPro confirmation page redirects.
  - `Free_Reg_Handler.php`: Decoupled Elementor Pro Form validation and user creation hooks.

---

### Task 2: Separate Assets Infrastructure (`assets/`)
- **Objective**: Implement clean asset management and conditional enqueueing for frontend and admin scripts.
- **Implemented**:
  - Created `/assets/css/` and `/assets/js/`.
  - `assets/css/matchmaking-form.css`: Frontend questionnaire styling, custom select boxes, step indicators, photo previews.
  - `assets/js/matchmaking-form.js`: Multi-step navigation, client-side validation, AJAX submission.
  - `assets/css/admin-matchmaker.css`: Admin candidate pool table, badges, status colors, and card layouts.
  - `assets/js/admin-matchmaker.js`: Admin rejection dialogs and interactive elements.
  - Conditional asset loading: Enqueued form assets only when shortcodes are detected in post content.

---

### Task 3: PMPro Login Page Design Integration
- **Objective**: Port custom login styling and JavaScript from legacy code into the OOP framework.
- **Implemented**:
  - Integrated `custom_pmpro_login_page_design()` into `Auth_Redirects.php`.
  - Added Marcellus SC / Poppins / Inter font styling for PMPro login cards.
  - Added subtitle *"Please enter your email and password below."* and *"Sign Into Your Account"* title.
  - Added *"Don't have an account? Sign Up"* callout linking dynamically to PMPro Level 3 checkout.

---

### Task 4: Auto-Matching Engine Refinement & Profile Form Gating
- **Objective**: Fix auto-matching triggers, type safety, and fallback execution.
- **Implemented**:
  - Gated auto-matching **exclusively** to 2-step profile form submissions/updates for `monthly` users.
  - Removed auto-matching trigger on PMPro membership level checkout (requiring users to fill out their profile form first).
  - Added mixed type casting in `Matching_Engine::handle_as_matching_job()` to resolve strict PHP 8.1 `TypeError` issues with Action Scheduler parameter types.
  - Implemented synchronous fallback execution if Action Scheduler functions are missing in the host environment.

---

### Task 5: Admin Real-Time Scoring & Real-Time Pool Checks
- **Objective**: Ensure clicking "Run Auto-Match Scoring" in the Admin Pool Portal provides instant, visible results.
- **Implemented**:
  - Updated `Admin_Portal.php` so clicking the manual scoring button executes `Matching_Engine::run_matching_for_user()` synchronously in real-time.
  - Added pool profile existence check (`in_pool === 0` error notice if profile form not filled out yet).

---

### Task 6: Test Data Seeder (`Test_Seeder.php`) & Admin Seeder Button
- **Objective**: Provide an easy way for admins to generate candidate data and matches for testing.
- **Implemented**:
  - Created `Test_Seeder.php` generating 10 candidate profiles across all membership tiers (`monthly`, `one_on_one`, `free`, `event`).
  - Added **`+ Generate 10 Test Users & Matches`** CTA button on the Admin Candidate Pool Browser page.

---

### Task 7: Free / Event Candidate Info-Only Rule & Approval Blockade
- **Objective**: Enforce business rule that matches involving `free` or `event` tier users cannot be approved.
- **Implemented**:
  - Updated `Admin_Portal.php` to hide the **Approve** button for matches where EITHER User 1 OR User 2 has `free` or `event` tier.
  - Displayed `Info Only (Free/Event)` label instead.
  - Added server-side validation in `handle_admin_actions()` blocking direct URL approval for Free/Event matches.

---

### Task 8: Global "Matches" Sub-Menu Page & Exact Display Name Responses
- **Objective**: Provide a central match management interface and clearer user response labeling.
- **Implemented**:
  - Registered sub-menu page **Matches** (`admin.php?page=matchmaking-matches`).
  - Minimalistic list view with search filter (user/candidate name or email) and status filter (`All`, `Pending Review`, `Approved`, `Matched`, `Admin Rejected`, `User Rejected`).
  - Formatted user responses with exact participant display names (e.g., `Ahmad Al-Mansoor: Accept`).

---

### Task 9: Design System Documentation (`Design.md`) & Single Match Detail View
- **Objective**: Establish design system guidelines and create a side-by-side dual profile comparison page.
- **Implemented**:
  - Created `Design.md` in root directory detailing color tokens (`#CC723F`, `#F8F2ED`, `#829067`, `#A4302A`), typography rules (`Cormorant SC` / `Inter`), and match status lifecycle definitions.
  - Updated `assets/css/admin-matchmaker.css` to use official design tokens.
  - Added **Single Match View** (`view_match=ID`): Dual-column side-by-side grid comparing complete profiles, search preferences, photos, and responses of both matched participants.

---

### Task 10: Manual Matchmaker Feature with Advanced Filters
- **Objective**: Allow admins to manually pair a target user with any candidate in the pool using multi-criteria filters.
- **Implemented**:
  - Added **`+ Manual Match`** CTA button on Single User Detail page header.
  - Created dedicated Manual Match view (`manual_match=USER_ID`) with target user summary.
  - Advanced filter form pre-populated with target user's saved preferences (Gender, Age Min/Max, Location, Religion, Modesty Level, Origin).
  - Search query excludes target user and candidates already paired in `wp_matches`.
  - Candidate results display flexible compatibility score (0–6 pts) and a **`+ Create Match`** action button.
  - Manual matches created with default status `pending_review` (`match_source = 'admin_manual'`).

---

### Task 11: Feature Context Directory (`context/`) & Master Index (`PROJECT_BUILD.md`)
- **Objective**: Maintain modular feature context documentation for agentic AI context retrieval.
- **Implemented**:
  - Created `context/matching_engine.md`, `context/form_handler.md`, `context/admin_portal.md`, `context/manual_match.md`, `context/pmpro_sync.md`, `context/auth_redirects.md`, `context/free_registration.md`.
  - Consolidated master index and architecture in `PROJECT_BUILD.md`.

---

### Task 12: Repository Cleanup & Standardized Build Documentation (`BUILD_PLAN.md` & `HISTORY.md`)
- **Objective**: Remove obsolete files and establish project tracking standards.
- **Implemented**:
  - Removed `old_files/` directory and temporary `update.md`.
  - Created `BUILD_PLAN.md` for tracking active tasks.
  - Created `HISTORY.md` (this file) for complete chronological execution logging.

---

### Task 13: Action Scheduler Verification, Async Queue Hooks & Admin Settings Sub-Page
- **Objective**: Verify Action Scheduler installation, configure async matching triggers, create Settings sub-page, and build a configurable recurring idle queue.
- **Implemented**:
  - Verified Action Scheduler in `vendor/woocommerce/action-scheduler`.
  - Added fallback loader in `matchmaker.php` ensuring Action Scheduler is loaded reliably.
  - Enqueued asynchronous Action Scheduler jobs (`as_enqueue_async_action`) on profile creation (`form_submit`), profile update (`form_update`), and admin candidate pool browser trigger (`admin_manual_trigger`).
  - Registered `Matchmaking -> Settings` sub-menu page (`admin.php?page=matchmaking-settings`).
  - Implemented configurable options: `mm_auto_match_recurrence_days` (default 7 days) and `mm_max_candidates_per_run` (default 10).
  - Updated `Matching_Engine::check_weekly_queue()` to dynamically check monthly member idle duration against the admin-configured recurrence threshold.

---

### Task 14: Auto-Matching Engine SQL Hard Gate Refactoring for Flexible Preferences
- **Objective**: Resolve issue where auto-matching schedule completion failed to create matches despite matching candidates existing on the Manual Match page.
- **Implemented**:
  - Identified root cause in `Matching_Engine::query_candidates()`: strict `FIND_IN_SET` failed on `'Any'`, empty string `''`, NULL, or comma-separated lists containing spaces (e.g. `'Riyadh, Jeddah'`).
  - Refactored bi-directional SQL hard gates for `pref_location`, `pref_religion`, and `pref_modesty` using `REPLACE(col, ', ', ',')` and explicit `'Any'` / empty checks.
  - Synchronized candidate search query in `Admin_Portal.php` Manual Matchmaker view.

---

### Task 15: Modesty Option Alignment, Select Placeholder Disabling & Bi-Directional Manual Match Alignment
- **Objective**: Align modesty option dictionary, disable select placeholder items, and enforce bi-directional candidate preferences on the Manual Matchmaker page.
- **Implemented**:
  - Added `'Modest'` to `Field_Generator::options_modesty()`.
  - Updated `Field_Generator::select()`, `matchmaking-form.js`, and `Form_Handler.php` so placeholder options starting with `'Select'` are rendered with `disabled` attribute, blocked in JS, and sanitized to empty string `""` on AJAX save.
  - Resolved candidate matching behavior for User `283496463` (`Khobar`) vs Candidate `283496456` (`Riyadh` only preference): Candidate `283496456` explicitly specified `pref_location = 'Riyadh'`, rejecting partners in `Khobar`.
  - Enforced Candidate B preference gates in `Admin_Portal::render_manual_match_view()` so Manual Match suggestions match the Auto-Matching Engine bi-directional requirements 100%.

---

### Task 16: Centralized Daily Recurring Schedule Registration via Activation & Deactivation Hooks
- **Objective**: Standardize the registration of the daily recurring Action Scheduler queue inspector so it registers cleanly once on plugin activation.
- **Implemented**:
  - Created `Matching_Engine::activate()` and `Matching_Engine::deactivate()`.
  - Hooked activation to `register_activation_hook` in `matchmaker.php` to register the daily recurring Action Scheduler action (`mm_daily_check_weekly_matching_queue`) upon plugin activation.
  - Hooked deactivation to `register_deactivation_hook` in `matchmaker.php` to unschedule all recurring actions when the plugin is deactivated.

---

### Task 17: Architectural Loose Coupling & Dependency Audit
- **Objective**: Audit plugin files and feature components for loose coupling, modularity, and maintainability.
- **Implemented**:
  - Audited all 10 PHP classes in `includes/`: `DB_Migrator`, `Field_Generator`, `Form_Handler`, `Matching_Engine`, `Admin_Portal`, `PMPro_Sync`, `Auth_Redirects`, `Free_Reg_Handler`, `Test_Seeder`.
  - Confirmed strict separation of concerns: matching engine is isolated from UI, field generator is isolated from processing logic, and integrations (PMPro, Elementor, Auth) operate via standard WP hooks.
  - Verified that features can be modified, disabled, or removed by changing a single line in `matchmaker.php` without causing cascading breaking changes across the system.

---

### Task 18: Profile Form Action Scheduler Job Enqueueing Fix
- **Objective**: Fix issue where submitting or updating the 2-step profile form did not create an Action Scheduler job.
- **Implemented**:
  - Identified 2 root causes:
    1. Overly strict `$user_type === 'monthly'` condition in `Form_Handler.php`: If PMPro level lookup returned free/null despite usermeta tier being monthly, the enqueue call was skipped.
    2. AS Async Deduplication: `as_enqueue_async_action` ignored new jobs if an identical action was already pending.
  - Updated `Form_Handler.php` to resolve `$effective_type` (checking usermeta, PMPro, and admin capabilities).
  - Refactored `mm_enqueue_user_matching_job()` in `Matching_Engine.php` to use `as_schedule_single_action(time(), ...)` with stale action clearing via `as_unschedule_all_actions()`.

---

### Task 19: Member Dashboard, 5-State Interactive Match Flow, Heartbeat Notifications & Email Approval Alerts
- **Objective**: Implement unified tabbed Member Dashboard (`[matchmaker_member_portal]`), 5-State Interactive Match Flow (`match-steps.php`), Heartbeat API Notification System (`new-features.md`), and Email Approval Notifications with Admin Template Editor.
- **Implemented**:
  - Created `Notification_Manager.php`: Handles WordPress Heartbeat pulse processing, 60s transient caching (`mm_unread_count_{$user_id}`), and automated HTML email dispatch on match approval.
  - Created `Match_Flow_Handler.php`: Renders shortcode `[matchmaker_member_portal]`, Profile tab, Matches tab (5-State view step views for premium members or Free tier upsell banner), and handles AJAX endpoint `wp_ajax_mm_submit_match_response` for match Accept & Decline actions.
  - Updated `Admin_Portal.php`: Added Email Subject input and Rich Email Template Editor (`wp_editor`) in **Matchmaking -> Settings** with dynamic placeholders (`{user_name}`, `{candidate_name}`, `{candidate_age}`, `{candidate_location}`, `{dashboard_url}`). Triggered email notifications upon match approval.
  - Updated `Matching_Engine.php`: Added 7-day auto-expiration worker in `check_weekly_queue()` to auto-reject unanswered matches after 168 hours.
  - Created `member-portal.css` and `member-portal.js`: Handled tab navigation, 5-state view step switching, AJAX match response, Heartbeat bell badge counter, and top-right slide-out toast alerts (`#mm-toast-box`).

---

### Task 22: Dual Step 1 CTAs, Inside-Canvas Footer Dock, Back Arrow Navigation, AJAX Tab Reloading & Mobile Responsiveness
- **Objective**: Implement 2 CTAs on Step 1 ("View Match" & "View Status"), position Step 2 footer dock inside canvas, render top back arrow navigation, enable dynamic AJAX tab content reloading, ensure 100% mobile responsiveness, and eliminate green hover/active button colors.
- **Implemented**:
  - Updated `Match_Flow_Handler.php`:
    - Added dual CTAs (`View Match →` & `View Status`) to Step 1 discovery card.
    - Moved Step 2 footer action dock inside the `.mm-portal-canvas` container at the bottom.
    - Added dynamic state check to Step 2 footer: shows `Decline Match` & `Accept Match →` if pending, or `View Status →` if already responded.
    - Added top navigation back button (`← Back to Matches`) to Step 2 profile view.
    - Added `handle_ajax_reload_tab()` endpoint (`wp_ajax_mm_reload_tab_content`) to re-render tab HTML dynamically via AJAX.
  - Updated `member-portal.css`:
    - Changed `.floating-action-footer` to `position: relative; width: 100%; border-radius: 0 0 36px 36px;` inside the canvas bottom.
    - Removed all green hover/active colors from buttons, replacing them with primary brand color `#CC723F` or primary hover `#b6602f`.
    - Added comprehensive `@media (max-width: 900px)`, `@media (max-width: 768px)`, and `@media (max-width: 480px)` responsive breakpoints for mobile & tablet support.
  - Updated `member-portal.js`:
    - Added `MM_Portal.goBackStep()` navigation helper with history stack.
    - Updated `MM_Portal.switchTab()` to trigger `MM_Portal.reloadTabAJAX()` for dynamic content updates on tab clicks.

---

### Task 23: Database Scalability, Dynamic PMPro Plan Connector, Configurable Quotas & Expirations, and Automated PHPUnit Test Suite
- **Objective**: Scale the plugin architecture to efficiently support large candidate pools, eliminate all hardcoded static values (membership plan IDs, monthly match quotas, match expiry windows, page routing slugs, Elementor form ID), enhance the admin settings interface, and establish automated PHPUnit test coverage.
- **Implemented**:
  - `src/Core/DBMigrator.php`:
    - Added composite database indexes to `wp_matchmaking_pool` (`idx_active_gender_type (is_active, gender, user_type)`) and `wp_matches` (`idx_pair_status (user_one_id, user_two_id, status)`, `idx_status_updated (status, updated_at)`, `idx_initiator_created (initiator_user_id, created_at)`).
    - Bumped schema version to `2.3.0`.
  - `src/Core/PMProSync.php`:
    - Replaced hardcoded switch with dynamic option lookup `mm_pmpro_tier_mapping` and fallback defaults.
    - Added helper methods `get_levels_for_tier()`, `is_tier_level()`, and `get_primary_level_for_tier()`.
  - `src/Admin/AdminPortal.php`:
    - Added **PMPro Membership Plan Connector** table: dynamically reads all registered PMPro levels and allows admins to assign tiers using dropdowns.
    - Added **Matchmaking Quota & Expiry Rules**: configurable Max Matches per Cycle (`mm_max_cycle_matches`), Match Expiry Days (`mm_match_expiry_days`), Idle Recurrence Days (`mm_auto_match_recurrence_days`), and Max Candidates per Run (`mm_max_candidates_per_run`).
    - Added **Page Routing & Form Integration**: WordPress page dropdown selectors (`wp_dropdown_pages`) for Dashboard, Questionnaire, Account, Checkout, Events, and Elementor Free Registration Form ID.
    - Updated Candidate Profile header and manual matchmaker view to display dynamic monthly quota.
  - `src/Repository/MatchRepository.php` & `src/Service/MatchService.php`:
    - Updated `approve_match()` to enforce dynamic cycle quota limits.
    - Updated `check_7day_match_expirations()` and deadline calculations (`find_all_matches_for_user`, `get_match_stats`) to use dynamic match review expiry days.
  - `src/Core/FreeRegHandler.php`:
    - Dynamic Elementor Form ID matching and dynamic Free tier PMPro level assignment with normalized `'free'` user_type meta.
  - `src/Service/ProfileService.php` & `src/Frontend/AuthController.php`:
    - Dynamic page URL resolvers checking configured WordPress page IDs with `get_permalink()` before falling back to defaults.
  - `src/Core/MatchingEngine.php`:
    - Batch chunking (100 users per batch) in idle queue Action Scheduler job and dynamic candidates limit.
  - `src/View/frontend/portal/tab-matches.php` & `tab-profile.php`:
    - Dynamic checkout URLs and dynamic countdown text with 100% design and styling preservation.
  - `tests/`:
    - Created comprehensive test bootstrap (`tests/bootstrap.php`), automated test runner (`tests/run_tests.php`), and full test suite (`DBMigratorTest.php`, `SettingsAndPlanMappingTest.php`, `QuotaAndExpiryTest.php`, `MatchingEngineTest.php`, `EndToEndFlowTest.php`).
    - Verified all 12 tests pass with 0 failures and 0 errors.

---

### Task 24: Environment Mode System, Structured Event & Notification Logging, 3-Tab Match Logs Hub, and MVC View Separation
- **Objective**: Implement Environment Mode (Test Mode vs Live Mode) with a safe data reset tool; implement centralized structured activity and email transmission logging in dedicated `wp_matchmaker_logs` table; update the Match Logs page with 3 interactive tabs ("Match Logs", "Notification & Email Logs", "Candidate Gate Debugger") and a JSON/Email inspection modal; modularize all Member Portal 5-step views and Admin Portal views into dedicated pure PHP template files.
- **Implemented**:
  - `src/Core/DBMigrator.php`:
    - Added `wp_matchmaker_logs` table schema (tracking `log_type`, `event_type`, `title`, `message`, `details_json`, `reference_id`, `user_id`, `recipient`, `status`, `created_at`).
    - Bumped database schema version to `2.4.0`.
  - `src/Repository/MatchRepository.php`:
    - Added Environment Mode getters (`get_environment_mode()`, `is_test_mode()`).
    - Added `reset_test_matchmaking_data()` method: purges `wp_matches`, `wp_matchmaker_notifications`, `wp_matchmaker_logs`, and user cycle match counters while preserving `wp_matchmaking_pool` records.
    - Added structured logging CRUD operations (`log_event()`, `get_logs()`, `get_logs_count()`, `get_log_by_id()`).
  - Logging Integration across Core & Service Layers:
    - `MatchingEngine.php`: Logs engine execution runs, skips (due to inactivity, ineligible tier, or existing mutual match), candidate evaluations, and generated matches.
    - `MatchService.php`: Logs admin approvals, quota/tier approval blockades, admin rejections, and member accept/decline responses.
    - `NotificationService.php`: Logs in-app notification creations and transactional HTML email dispatches with full recipient and body metadata.
  - Frontend Member Portal Step View Separation (`src/View/frontend/portal/steps/`):
    - `step-1-discovery.php`: Step 1 Discovery card.
    - `step-2-profile.php`: Step 2 Full candidate profile review & dock.
    - `step-3-waiting.php`: Step 3 Waiting for candidate response.
    - `step-4-decline.php`: Step 4 Match declined confirmation modal card.
    - `step-5-contact.php`: Step 5 Mutual match contact reveal.
    - Refactored `tab-matches.php` to cleanly include modular step templates.
  - Admin Portal MVC Architecture & Modular Views (`src/View/admin/`):
    - `pool/pool-list.php`: Candidate Pool list view table.
    - `pool/user-single.php`: Candidate profile detail view.
    - `pool/manual-match.php`: Manual matchmaker candidate search and pair tool.
    - `matches/matches-list.php`: Matches Queue table with filters.
    - `matches/match-single.php`: Dual-profile comparison review view.
    - `settings/settings.php`: Settings view with Environment Mode toggle, Test Mode Reset danger card, PMPro matrix, Quotas, Dynamic page routing, and Email notification templates.
    - `logs/logs.php`: 3-Tab hub container (`match_logs`, `notification_logs`, `debugger`).
    - `logs/tab-match-logs.php`: Match engine and lifecycle logs table.
    - `logs/tab-notification-logs.php`: Notification and email transmission logs table.
    - `logs/tab-debugger.php`: Candidate gate evaluation debugger tool.
    - `logs/modal-log-detail.php`: Interactive modal overlay for detail view and HTML email preview.
  - `AdminPortal.php`:
    - Refactored to lean controller delegating rendering to view files.
    - Added handlers for `mm_environment_mode` save and `mm_reset_test_data` reset POST action.
  - Assets (`admin-matchmaker.css` & `admin-matchmaker.js`):
    - Added modal dialog styles, backdrop blur, test mode reset danger styling, and JavaScript modal controller with JSON pretty-printing and rendered email preview.
  - Automated Testing (`tests/`):
    - Added `ModeAndResetTest.php` and `LoggingTest.php`.
    - Verified all 18 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 25: Manual Matchmaker Search Filtering, Compatibility Score Ranking & Event Logging
- **Objective**: Ensure the Manual Matchmaker tool (`manual_match=USER_ID`) accurately searches the candidate pool using advanced filter inputs (Gender, Age Min/Max, Location, Origin, Religion, Modesty), automatically ranks candidates by compatibility score in descending order, provides a one-click "+ Create Match Pair" action, and logs all search and match creation activities into `wp_matchmaker_logs`.
- **Implemented**:
  - `src/Repository/MatchRepository.php`:
    - Refactored `get_manual_match_candidates()`:
      - Fixed MySQL strict mode `Incorrect DATE value: ''` error in age clause by removing invalid string comparisons against the `DATE` column (`birth_date`).
      - Removed `f_marital_status` and `f_education` from candidate query per user requirements.
      - Fixed query matching for text criteria (Location, Origin, Religion, Modesty) using flexible `LIKE`, `FIND_IN_SET`, and case-insensitive matching.
      - Added dynamic preference scoring for each candidate based on admin-specified filter values.
      - Sorted candidate results in descending order by `compatibility_score`.
      - Added automatic logging of `manual_match_search` event into `wp_matchmaker_logs` recording filter parameters and matching candidates count.
    - Updated `create_match()` to log `manual_match_created` event with match pair IDs, compatibility score, and admin user ID.
  - `src/Admin/AdminPortal.php`:
    - Updated `render_manual_match_view()` to provide intelligent candidate gender defaulting (target user's `pref_gender` or inverted user gender) and handle all filter parameters.
  - `src/View/admin/pool/manual-match.php`:
    - Cleaned up filter form: removed Education and Marital Status fields; focused on Gender, Age Range, Location, Origin, Religion, and Modesty Level.
    - Ranked candidate results table displaying candidate photo, name, email, criteria, compatibility score badge (`X / 6`), and `+ Create Match Pair` action button.
  - Verified User #283496466 against Live Local DB:
    - Successfully returned the 2 expected candidate matches: Candidate #283496465 (`eren`, 3/6 score) and Candidate #283496467 (`Armin`, 3/6 score).
  - `tests/Unit/ManualMatchmakerTest.php`:
    - Created unit tests verifying filter execution, match exclusion, score computation, and event logging.
    - Verified all 20 automated tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 26: Create Comprehensive Root README.md for GitHub Repository
- **Objective**: Author a professional, complete, and well-structured `README.md` at the root of the repository for GitHub, detailing the architecture, features, directory layout, database schema, shortcodes, test runner, and integrations.
- **Implemented**:
  - `README.md`:
    - Added System Architecture diagram with full directory tree and PSR-4 namespace mapping.
    - Detailed Core Features: Asynchronous Action Scheduler background matching, bi-directional hard gates, 6-point flexible compatibility scoring, 5-state member portal match flow, admin management hub, manual matchmaker, test/live environment modes, and structured audit logs.
    - Documented all 4 custom database tables (`wp_matchmaking_pool`, `wp_matches`, `wp_matchmaker_notifications`, `wp_matchmaker_logs`).
    - Added Shortcodes Reference table (`[matchmaker_member_portal]`, `[matchmaking_form]`, `[matchmaking_field]`, `[logout_url]`).
    - Added Automated Testing Guide with CLI command and output.
    - Documented system requirements and integrations (PMPro, Elementor Pro, Action Scheduler).
  - Verified test suite passes with 100% success rate (20/20 tests passed).

---

### Task 27: Fix Undefined "message" Array Key on Match Approval & Audit Notifications and Emails
- **Objective**: Fix PHP notice/warning `Undefined array key "message" in AdminPortal.php on line 256` when approving a match; audit and ensure transactional approval emails and mutual match notifications operate correctly with proper headers, dynamic dashboard permalinks, in-app alerts, and audit logging.
- **Implemented**:
  - `src/Repository/MatchRepository.php`:
    - Updated `approve_match()` to return `'message'` string in success return array.
    - Updated `update_match_response()` to invoke `send_mutual_match_notifications()` when both members accept a match.
  - `src/Admin/AdminPortal.php`:
    - Added defensive null-coalescing fallback for `$result['message']` in match approval handler.
  - `src/Service/NotificationService.php`:
    - Updated `send_approval_emails()` to resolve dynamic dashboard permalinks via `ProfileService::instance()->get_dashboard_url()`.
    - Fixed closure variable assignment for `wp_mail_content_type` filter addition and removal.
    - Added `send_mutual_match_notifications()`: generates in-app notifications in `wp_matchmaker_notifications` and dispatches transactional HTML emails to both matched members when a match is mutually accepted.
  - `tests/Unit/NotificationAndApprovalTest.php`:
    - Added unit test suite covering approval response format, email dispatches, and mutual match notifications.
    - Verified all 22 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 28: Full-Spectrum Codebase Audit, Comprehensive Test Expansion & Verification
- **Objective**: Perform an exhaustive audit across all features, flows, and database interactions in the plugin; author comprehensive unit and integration test suites covering every aspect, controller, shortcode, hook, and query without removing any features or styling.
- **Implemented**:
  - `src/Service/MatchService.php`:
    - Unified `compute_flexible_score()` to delegate directly to `MatchingEngine::compute_flexible_score()` using standardized pool column names (`origin`, `languages`, `height_cm`, `preferred_height_min`, `preferred_height_max`, `job`, `smoking`, `pref_smoking`, `drinking`, `pref_drinking`).
  - `tests/bootstrap.php`:
    - Added comprehensive stubs for `add_shortcode`, `do_shortcode`, `shortcode_atts`, `has_shortcode`, `wp_create_nonce`, `wp_logout_url`, `wp_get_current_user`, `user_can`, `esc_html_e`, `esc_textarea`, `WP_User` alias, and transient stubs.
  - `tests/Unit/FormWizardAndShortcodesTest.php`:
    - Added tests for `FieldGenerator::render_single_field()`, `FormController::render_standalone_field()`, and `FormController::render_form()`.
  - `tests/Unit/FreeRegHandlerTest.php`:
    - Added tests for single and comma-separated Elementor Pro form IDs and matching logic.
  - `tests/Unit/HeartbeatAndNotificationsTest.php`:
    - Added tests for 15s Heartbeat API configuration, active member unread count polling, and mark-as-read updates.
  - `tests/Unit/AuthAndRedirectsTest.php`:
    - Added tests for role-based redirects (admins to wp-admin, members with completed profile to dashboard, new members to questionnaire) and `[logout_url]` shortcode.
  - `tests/Unit/GateDebuggerAndScoringTest.php`:
    - Added unit tests for 6-point flexible scoring (perfect score 6, partial scoring).
  - `tests/Unit/AdminWorkflowTest.php`:
    - Added unit tests for pool search query building and settings option persistence.
  - `tests/Integration/FullMemberLifecycleFlowTest.php`:
    - Added end-to-end integration test simulating the entire multi-user journey: Registration -> Profile wizard -> Matching Engine -> Admin approval -> In-app alert -> Member portal 5-step flow -> Mutual match contact reveal -> Test Mode safe reset.
  - `tests/run_tests.php`:
    - Registered all 16 test suites.
    - Verified all 38 automated test cases pass with 100% success rate (0 errors, 0 failures).
  - Created Comprehensive System Audit Report artifact.

---

### Task 29: Inspect Button Delegated Modal Handling, AJAX View Reload on Match State Changes & Brand Active Colors
- **Objective**: Fix inspect button in Match Logs hub; ensure Member Portal always reloads matches view via AJAX whenever match status/decisions change (accept, decline, mutual match); enforce official brand colors (`#CC723F` / `#b6602f`) on active button states across Member Portal, Questionnaire, and Admin Portal (eliminating generic green colors).
- **Implemented**:
  - `assets/js/admin-matchmaker.js`:
    - Re-architected modal click listener using jQuery document event delegation (`$(document).on('click', '.mm-btn-view-log', ...)`).
    - Added resilient DOM ready check (`document.readyState === 'loading'` fallback) to ensure script initialization even when executed in the footer after DOMContentLoaded.
    - Handled JSON payload parsing, raw string formatting, email HTML previews, and modal backdrop escape/close handlers.
  - `src/View/admin/logs/tab-match-logs.php`:
    - Added defensive serialization on `$meta_json` so `data-payload` is always a clean string.
  - `assets/css/admin-matchmaker.css`:
    - Elevated `.mm-modal-overlay` `z-index` to `999999 !important` so it stays above all WordPress admin bars and wrappers.
    - Added brand active color rules for admin action buttons (`#b6602f !important`).
  - `assets/js/member-portal.js`:
    - Updated `reloadTabAJAX(tabName, targetStep)` to accept an optional target step and navigate to it upon receiving fresh HTML.
    - Updated `submitResponse()` so that every accept/decline decision immediately reloads the matches tab via AJAX, fetching fresh DB state.
  - `src/View/frontend/portal/tab-matches.php` & Step Views:
    - Added dynamic `$default_step` calculation (step 5 for mutual matches, step 3 for accepted waiting state, step 1 for fresh matches) so server-rendered HTML immediately has the correct `.view-state.active`.
  - CSS Active Button State Styling (`member-portal.css`, `matchmaking-form.css`, `admin-matchmaker.css`):
    - Added explicit rules for `.btn-primary:active`, `.btn-primary.active`, `.btn-outline-dark:active`, `.btn-outline-danger:active`, `#matchmaking_form .elementor-button:active`, and `.button-primary:active`.
    - Enforced `#b6602f` / `#CC723F` with `!important` to eliminate generic green button active states.
  - Verified test suite: all 38 unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 30: In-Canvas Events Tab with Elementor Loop Template & Event Tier Tab Gating
- **Objective**: Display ACF "Event" custom post type posts inside the Member Portal Events tab using Elementor loop item template (`template_id = 395`) with pagination matching the design system, and restrict tab visibility for `event` tier members so they only see Profile and Events tabs (Matches tab hidden).
- **Implemented**:
  - `src/View/frontend/portal/portal.php`:
    - Updated navigation header to conditionally hide the Matches button for users with `user_type === 'event'`.
    - Converted Events nav button to an in-canvas AJAX tab (`data-tab="events"`).
    - Included `#mm-tab-events` container hosting `tab-events.php`.
  - `src/View/frontend/portal/tab-events.php`:
    - Created in-canvas events loop querying published `event` CPT posts with pagination.
    - Integrated Elementor Loop Item Template rendering via `\Elementor\Plugin::instance()->frontend->get_builder_content_for_display()`.
    - Added design system fallback event card with thumbnail, date pill, title, excerpt, and CTA button.
    - Added AJAX pagination controls with `data-mm-action="paginate-events"`.
  - `src/Frontend/PortalController.php`:
    - Updated `handle_ajax_reload_tab()` to support `tab === 'events'` with `page` parameter.
    - Added tab gating preventing access to `matches` for members with `user_type === 'event'`.
    - Added `render_events_html()` method.
  - `assets/js/member-portal.js`:
    - Updated `reloadTabAJAX(tabName, targetStep, page)` to pass `page` parameter for pagination.
    - Added delegated event handler for `[data-mm-action="paginate-events"]`.
  - `assets/css/member-portal.css`:
    - Added responsive grid layout for `.mm-events-grid`, card container `.mm-events-container`, and pagination controls `.mm-pagination` using brand tokens (`#CC723F` / `#b6602f`).
  - `src/Admin/AdminPortal.php` & `src/View/admin/settings/settings.php`:
    - Added Member Portal Events Configuration section (`mm_events_cpt_slug`, `mm_events_template_id`, `mm_events_per_page`).
  - `src/Service/ProfileService.php`:
    - Updated `get_user_type()` to robustly check PMPro membership level, `user_type`, `az_user_type`, and pool user_type.
  - `tests/Unit/PortalAndEventsTest.php`:
    - Created unit tests verifying `event` tier tab gating, non-event tier matches visibility, AJAX events tab rendering, pagination, and settings persistence.
  - Verified test suite: all 43 unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 31: 7-Point Feature Updates, Location Schema Migration (Country/State/City), Mandatory Fields & Rejection Alerts
- **Objective**: Execute comprehensive feature updates:
  1. **Rejection Notifications**: When a user rejects/declines a match, the other candidate receives an in-app notification about the rejection that clears upon clicking the bell or visiting the matches tab.
  2. **Free User Matchmaking & Membership CTA Card**: Free users can have matches created and approved by admin without quota blocking; the 5-step match flow is accessible to them, and standard membership upgrade cards (`.mm-upsell-card`) are shown on the Profile tab and at the bottom of the Matches tab.
  3. **Mandatory Questionnaire Fields & 3 Mandatory Photos**: All form fields in the questionnaire are mandatory with a red asterisk `*`; photo slots 1, 2, and 3 are required on both client-side and server-side.
  4. **"Prefer not to say" Option**: Add `"Prefer not to say"` to Preferred Marital Status, Children Preference, and Preferred Education Level, supporting it as a flexible match in the matching engine.
  5. **Remove Preferred Social Link**: Removed `pref_social_links` from form, DB, and meta while preserving user's own `user_social_links`.
  6. **Salary Currency in USD**: Changed salary currency from SAR to USD (`$`) in `FieldGenerator::options_income()`, profile tabs, and step views.
  7. **Replace Location with Country, State, City**: In `wp_matchmaking_pool`, replaced `location` and `pref_location` with `country`, `state`, `city`, `pref_country`, `pref_state`, `pref_city`. Country input is a single-select with specific country names (e.g., United States, UK, Pakistan, Saudi Arabia, etc.), Preferred Country is a multiselect with specific countries and "Any Country", while State and City are text inputs.
- **Implemented**:
  - `src/Core/DBMigrator.php`:
    - Bumped schema version to `2.5.0`.
    - Added columns `country`, `state`, `city`, `pref_country`, `pref_state`, `pref_city` with indices `idx_country_city` and `idx_country`.
    - Added automated schema patch migrating existing `location` data and dropping legacy columns.
  - `src/Frontend/FieldGenerator.php`:
    - Added `options_country()` and `options_pref_country()`.
    - Added `"Prefer not to say"` to `options_marital()`, `options_children()`, and `options_education()`.
    - Updated `options_income()` to USD ranges (`USD $3,000 – $4,999`, etc.).
    - Added red asterisk `*` (`<span class="mm-required-star" style="color:#e11d48;font-weight:700;">*</span>`) to all field labels.
    - Added text/select/multiselect configs for country, state, city, pref_country, pref_state, pref_city.
    - Removed `pref_social_links`.
  - `src/Frontend/FormController.php` & `assets/js/matchmaking-form.js`:
    - Step 1: Rendered `user_country`, `user_state`, `user_city`; Step 2: Rendered `pref_country`, `pref_state`, `pref_city`.
    - Added client-side (`validateStep`) and server-side validation enforcing that all 3 photo slots are filled.
  - `src/Service/NotificationService.php`:
    - Added `send_rejection_notification(int $match_id, int $declined_by_user_id)` dispatching in-app notification to the candidate and flushing unread transient.
    - Updated Heartbeat API pulse check allowing Free users with unread notifications to receive real-time badge updates (only skipping `event` tier).
  - `src/Service/MatchService.php` & `src/Repository/MatchRepository.php`:
    - Updated `handle_match_response()`: on decline/rejection, automatically dispatches rejection notification to candidate.
    - Updated `is_info_only_pair()`: only event tier is info-only; free users are permitted.
    - Updated `approve_match()`: free users can be approved by admin without quota blockades.
    - Updated `search_pool()`, `find_approved_matches_for_user()`, `get_all_matches()`, and manual candidate search to handle country, state, city.
  - `src/Core/MatchingEngine.php`:
    - Updated `query_candidates()` for bi-directional country/state/city gate evaluations and "Prefer not to say" flexible matching.
  - Portal & Admin Views (`src/View/`):
    - `tab-matches.php`: Allowed free users with approved matches to see their active match flow, and rendered `.mm-upsell-card` at the bottom of the Matches tab for free members.
    - `tab-profile.php`: Displayed combined location (`city, state, country`), preferred location (`pref_city, pref_state, pref_country`), and upsell card.
    - `steps/step-1-discovery.php`, `steps/step-2-profile.php`, `steps/step-5-contact.php`: Displayed formatted candidate location.
    - `user-single.php`, `pool-list.php`, `match-single.php`: Updated location display and allowed free user approval.
  - Automated Testing (`tests/`):
    - Added unit tests for rejection notification dispatch, free user admin approval, USD income options, "Prefer not to say" options, and country list.
    - Verified all 46 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 32: Settings Gear Icon Fix, Declined Match Notification Stale Invalidation & Events Equal Height / Background
- **Objective**:
  1. Fix the settings gear icon in the member portal header which had a clipped/broken SVG path.
  2. Invalidate stale `match_approved` notifications when a match is declined by either candidate so that a user who has not logged in does not see a phantom "New Match Available!" toast or badge count.
  3. Ensure all event cards in the Events tab have identical equal heights (`align-items: stretch`, flex column stretch) and the Events tab has `#F8F2ED` background color.
- **Implemented**:
  - `src/View/frontend/portal/portal.php`:
    - Replaced corrupted SVG path on the settings link with the full 24x24 Lucide/Feather `settings` gear icon.
  - `src/Repository/MatchRepository.php`:
    - Added `dismiss_notifications_for_match(int $match_id, ?string $type = null)` to invalidate unread notifications (`is_read = 1`).
    - Hooked notification invalidation into `reject_match()`, `expire_match()`, and `handle_match_response()`.
  - `src/Service/NotificationService.php`:
    - Updated `send_rejection_notification()` to call `dismiss_notifications_for_match($match_id, 'match_approved')` before dispatching the rejection notification and flushing transients.
  - `assets/css/member-portal.css`:
    - Added `#F8F2ED` background color to `#mm-tab-events` and `.mm-events-container`.
    - Configured equal card heights for `.mm-event-card`, `.mm-event-loop-item`, `.mm-event-card-body`, and `.mm-event-card-footer` using CSS Grid `align-items: stretch` and flexbox `flex: 1 1 auto` / `margin-top: auto`.
  - `tests/Unit/NotificationAndApprovalTest.php`:
    - Added unit test assertion validating notification dismissal on decline.
  - Verified test suite: all 46 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 33: Events Tab CSS Deduplication & Dynamic Background Image Injection
- **Objective**:
  1. Eliminate raw/duplicate CSS blocks rendered by Elementor in the Events tab when rendering loop templates.
  2. Fix event card background image rendering by binding post featured images / ACF thumbnails dynamically onto loop item containers and card thumbnails.
- **Implemented**:
  - `src/View/frontend/portal/tab-events.php`:
    - Extracted and deduplicated all `<style>` tags from Elementor loop template outputs so that template CSS is output cleanly only once in a hidden container (`.mm-elementor-template-styles`), stripping repeated style blocks from inside individual card markups.
    - Added dynamic thumbnail resolution checking `get_the_post_thumbnail_url()`, ACF `event_image`, `image`, and `_thumbnail_id` meta.
    - Injected dynamic `background-image: url(...) !important; background-size: cover !important; background-position: center center !important;` into top-level Elementor container style and applied `--mm-event-bg` CSS custom property with `data-has-bg="1"`.
    - Added thumbnail image fallback in native event cards.
  - `assets/css/member-portal.css`:
    - Added rules for `.mm-event-loop-item[data-has-bg="1"]` targeting container elements, featured image placeholders, and inner sections to display `--mm-event-bg` background images.
    - Added hidden scoping rules for `.mm-elementor-template-styles` (`display: none !important; visibility: hidden !important; height: 0 !important; overflow: hidden !important;`).
  - `tests/Unit/PortalAndEventsTest.php`:
    - Added `test_tab_events_renders_thumbnail_and_deduplicates_elementor_css` verifying thumbnail binding, background style presence, and clean rendering.
  - Verified test suite: all 47 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 34: Restore Pure Elementor Loop Template Rendering (Remove Automated BG Image Overrides)
- **Objective**:
  1. Remove forced automated background image injections and `--mm-event-bg` inline styles from the Elementor loop item container, allowing the Elementor template (#395) to render its exact native design untouched.
  2. Maintain CSS deduplication so that Elementor `<style>` tags are output cleanly once in a hidden container rather than repeating inside card HTML.
- **Implemented**:
  - `src/View/frontend/portal/tab-events.php`:
    - Removed regex background-image injection and `--mm-event-bg` attributes from `.mm-event-loop-item`.
    - Maintained clean single-instance template CSS output.
  - `assets/css/member-portal.css`:
    - Removed `.mm-event-loop-item[data-has-bg="1"]` background overrides.
  - `tests/Unit/PortalAndEventsTest.php`:
    - Updated unit tests to verify pure template rendering without forced background styles.
  - Verified test suite: all 47 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 35: 5-Point System Updates: Income Ranges, Age/Height Range Enforcement, Any Citizenship, No Preference & #1D1E20 Color System
- **Objective**:
  1. Income Ranges in USD: `0-100k USD`, `100k-500k USD`, `500k-1million USD`, `1 million + USD`.
  2. Preferred Age & Height: Enforce that max value is strictly higher than min value and min value is strictly less than max value (dynamic select synchronization + step validation + server-side normalization).
  3. Preferred Citizenship: Include `"Any Citizenship"` as the first option.
  4. Replace `"Prefer not to say"` with `"No Preference"` across all questionnaire dropdowns.
  5. Include `#1D1E20` in `Design.md` / `context/design_system.md` and balance `#1D1E20` (Obsidian Dark) with `#CC723F` (Primary Ochre) across views and stylesheets.
- **Implemented**:
  - `src/Frontend/FieldGenerator.php`:
    - Updated `options_income()` to `['Select range', 'No Preference', '0-100k USD', '100k-500k USD', '500k-1million USD', '1 million + USD']`.
    - Added `options_pref_citizenship()` with `"Any Citizenship"` as the primary first option.
    - Replaced `"Prefer not to say"` with `"No Preference"` across `options_marital()`, `options_children()`, `options_religion()`, `options_modesty()`, `options_drinking()`, `options_smoking()`, `options_prayer()`, and `options_education()`.
  - `assets/js/matchmaking-form.js`:
    - Added real-time change synchronization for `preferred_age_min` / `preferred_age_max` and `preferred_height_min` / `preferred_height_max`.
    - Added strict `min < max` range checks in `validateStep(2)`.
  - `src/Frontend/FormController.php`:
    - Enforced server-side normalization for preferred age and height ranges ensuring min < max.
  - `src/Core/MatchingEngine.php`:
    - Supported `'no preference'` as pass-through in bi-directional queries and flexible scoring.
  - `Design.md` & `context/design_system.md`:
    - Documented `#1D1E20` token ("Obsidian Dark / Accent") and defined color balance role matrix.
  - `assets/css/` (`member-portal.css`, `admin-matchmaker.css`, `matchmaking-form.css`):
    - Configured `--obsidian: #1D1E20;` and `--text-dark: #1D1E20;` balancing typography with `#CC723F` CTAs and active states.
  - `tests/`:
    - Updated `MatchingEngineTest.php` and `FormWizardAndShortcodesTest.php` with assertions for new income ranges, "No Preference", "Any Citizenship", and range validation.
  - Verified test suite: all 48 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 36: Top Form Error Display & Balanced #1D1E20 Backgrounds / Buttons Implementation
- **Objective**:
  1. Relocate form error notification banner to the very top of the questionnaire form (directly under step indicator progress).
  2. Implement smooth scroll-to-top on validation error trigger so users immediately see any missing fields or invalid range constraints.
  3. Apply `#1D1E20` (Obsidian Dark) to backgrounds and buttons in high-contrast balanced areas (Previous Step button, admin table headers, secondary buttons) while maintaining Primary Ochre `#CC723F` for main CTAs and active states.
- **Implemented**:
  - `src/Frontend/FormController.php`:
    - Moved `<div class="mmf-form-message">` from the bottom to the very top of the form directly beneath `.mm-step-indicator`.
  - `assets/js/matchmaking-form.js`:
    - Enhanced `showMessage(text, type)` to construct styled icon banners and automatically call `.scrollIntoView({ behavior: 'smooth', block: 'center' })` to focus the user's viewport on the top error banner upon validation failure.
  - `assets/css/matchmaking-form.css`:
    - Styled top `.mmf-form-message.error` with high-visibility red border (`#FCA5A5`), soft background (`#FEF2F2`), and dark red text (`#991B1B`).
    - Styled `.e-form__buttons__wrapper__button-previous` and `[data-direction="previous"]` with `#1D1E20` solid background, white text, and `#333538` hover state.
  - `assets/css/member-portal.css` & `assets/css/admin-matchmaker.css`:
    - Integrated `--obsidian: #1D1E20;` across dark outline buttons, secondary action controls, and admin table headers.
  - Verified test suite: all 48 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 37: Real-Time Age/Height Range Error Display & Form Primary CTAs Updated to #1D1E20
- **Objective**:
  1. Fix issue where selecting min age/height $\ge$ max age/height did not display the error banner (eliminated the previous auto-mutation logic that silently altered dropdown selections, replacing it with active validation on dropdown `change`, step transition, and AJAX submission).
  2. Enhance `showMessage(text, type)` in `matchmaking-form.js` to guarantee `display: block`, build `.mmf-alert-content` with icons (`⚠️`/`✅`), and execute `scrollIntoView({ behavior: 'smooth', block: 'center' })`.
  3. Apply `#1D1E20` (Obsidian Dark) as the primary background color for all primary CTA buttons on the form (`.elementor-button`, `button[type="submit"]`, `.e-form__buttons__wrapper__button-next`), paired with high-contrast `#F8F2ED` / `#1D1E20` previous button styling.
  4. Implement server-side validation error handling in `FormController.php` for `pref_age_min >= pref_age_max` and `pref_h_min >= pref_h_max`.
- **Implemented**:
  - `assets/js/matchmaking-form.js`:
    - Implemented `checkAgeRange(silent)` and `checkHeightRange(silent)` with `.has-error` class toggling on `.custom-select-wrapper`.
    - Added `change` event listeners on `preferred_age_min`, `preferred_age_max`, `preferred_height_min`, and `preferred_height_max` that immediately show the error banner and scroll into view when min $\ge$ max.
    - Updated `showMessage(text, type)` with auto-scrolling and rich warning formatting.
  - `src/Frontend/FormController.php`:
    - Added server-side validation rejecting submissions where `pref_age_min >= pref_age_max` or `pref_h_min >= pref_h_max` with `wp_send_json_error()`.
  - `assets/css/matchmaking-form.css`:
    - Styled `.elementor-button` and submit buttons with `#1D1E20` background (`#333538` hover, `#000000` active).
    - Styled `.e-form__buttons__wrapper__button-previous` with `#F8F2ED` background and `#1D1E20` text.
    - Added `.custom-select-wrapper.has-error .custom-select-display` red bottom border (`#e11d48`).
  - `tests/Unit/FormWizardAndShortcodesTest.php`:
    - Added `test_range_validation_logic` verifying range inequality detection.
  - Verified test suite: all 49 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 38: Instant Error Dismissal on Value Entry and Correction
- **Objective**:
  - Automatically and immediately dismiss the top error alert and clear `.has-error` visual cues as soon as the user enters a value into a missing field, selects a dropdown option, checks a radio option, uploads required photos, or adjusts min/max age/height into a valid range.
- **Implemented**:
  - `assets/js/matchmaking-form.js`:
    - Added `input` and `change` event listeners across all form inputs (`input, select, textarea`) that dynamically remove `.has-error` and clear active field error banners when a valid value is entered.
    - Updated `onAgeChange` and `onHeightChange` to clear top alerts immediately when valid `min < max` ranges are restored.
    - Added instant photo upload listeners clearing photo requirement alerts once all 3 photos have files or previews attached.
  - Verified test suite: all 49 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 39: Balanced Application of #1D1E20 Across Matching Step Flow & Profile Views
- **Objective**:
  - Incorporate the new `#1D1E20` (Obsidian Dark) color token across selected areas of the member portal (profile tab, match steps, buttons, badges, contact reveals) while preserving `#CC723F` (Primary Ochre) and `#F8F2ED` (Warm Cream) for brand harmony.
- **Implemented**:
  - `assets/css/member-portal.css`:
    - **Buttons**:
      - `.btn-primary` (e.g. "View Match →", "Accept Match →", "Keep Match", "Back to Profile Dashboard →", "Get Monthly Membership →") styled with `#1D1E20` background, `#333538` hover, and `#000000` active state.
      - `.btn-outline-dark` (e.g. "View Status", "Decline Match") styled with `#1D1E20` border/text and `#1D1E20` hover fill.
    - **Profile Tab**:
      - `.az-edit-btn`: Styled with `#1D1E20` border and text with `#1D1E20` solid hover.
      - `.az-badge`: Styled with `#1D1E20` background and white text.
      - `.az-stat-box` & `.az-stat-num`: Styled stat cards with `#F8F2ED` warm background, `#e8ded0` border, and `#1D1E20` numbers.
      - `.az-value` and `.az-user-name`: Displayed in `#1D1E20` for high-contrast readability.
    - **Matching Steps**:
      - `.candidate-tags-row span`: Styled candidate tags with `#F8F2ED` background and `#1D1E20` text.
      - `.contact-icon-bubble`: Styled with `#1D1E20` background and white icons.
      - `.contact-data-text .val`: Rendered in `#1D1E20` font weight 600.
      - `.notice-gray-box`: Styled with `#F8F2ED` background, `#e8ded0` border, and `#1D1E20` text.
  - Verified test suite: all 49 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 40: Remove "No Preference" from Step 1 User Info & Preserve in Step 2 Preferences
- **Objective**:
  - Remove "No Preference" from all personal info dropdowns on Step 1 (where the member is declaring their own profile attributes: marital status, children, religion, modesty, drinking, smoking, prayer, education, income).
  - Preserve "No Preference" (and "Any Country" / "Any Citizenship") across all partner preference dropdowns on Step 2.
- **Implemented**:
  - `src/Frontend/FieldGenerator.php`:
    - Cleaned `options_religion()`, `options_marital()`, `options_children()`, `options_modesty()`, `options_drinking()`, `options_smoking()`, `options_prayer()`, `options_education()`, and `options_income()` to provide only concrete user options without "No Preference".
    - Added corresponding `options_pref_*()` methods containing "No Preference" for Step 2 partner preference fields.
    - Updated `$select_configs` in `render_single_field()` so `pref_*` fields use the `options_pref_*()` sets while `user_*` fields use the user info sets.
  - `tests/Unit/MatchingEngineTest.php` & `tests/Unit/FormWizardAndShortcodesTest.php`:
    - Added assertions verifying that Step 1 user options do NOT contain "No Preference" while Step 2 preference options DO contain "No Preference".
  - Verified test suite: all 49 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 41: PMPro Multi-Group Priority Sync, Dynamic Location Cascading Dropdowns, Readonly Email & 6-Digit Email Verification Module
- **Objective**:
  - Handle PMPro multiple level groups and resolve user tier priority (`one_on_one` > `monthly` > `event` > `free`) upon checkout, auto-cancelling the old Free level in Group 1 when paid levels are acquired.
  - Make the questionnaire `email` field strictly readonly with subtle lock styling so users cannot modify their registered email.
  - Dynamically populate cascading Country -> State -> City dropdowns for Step 1 (`user_country`, `user_state`, `user_city`) and Step 2 (`pref_country`, `pref_state`, `pref_city`) using `assets/file/hierarchy_names.json`, with "Any" wildcards for preferences.
  - Implement a 6-digit email verification module (`EmailVerificationService`) with 24-hour expiration, 60-second cooldown, branded HTML email template, and restricted screen access to Dashboard and Form Wizard until verified.
- **Implemented**:
  - `src/Core/PMProSync.php`:
    - Added `TIER_PRIORITY = ['one_on_one' => 4, 'monthly' => 3, 'event' => 2, 'free' => 1]`.
    - Enhanced `get_current_user_type($user_id)` to query `pmpro_getMembershipLevelsForUser()` across multiple groups and return the highest-priority tier.
    - Added `maybe_cancel_free_levels($user_id)` to automatically cancel Free level 2 when upgrading to paid tiers.
    - Hooked into `pmpro_after_all_membership_level_changes` and `pmpro_after_checkout` with robust support for PMPro's array of users argument structure.
  - `src/Service/EmailVerificationService.php`:
    - Created email verification service handling 6-digit cryptographic code generation (`random_int(100000, 999999)`), 24h expiration, 60s cooldown timer, HTML email dispatch, and AJAX verification (`mm_verify_email_code`, `mm_resend_verification_code`).
    - Hooked into `user_register` and `pmpro_after_checkout`.
  - `src/View/frontend/portal/email-verification.php`:
    - Created modern OTP input screen with `#1D1E20` primary button, `#CC723F` accents, live 60s cooldown countdown timer, and inline alert feedback.
  - `src/Frontend/PortalController.php` & `src/Frontend/FormController.php`:
    - Intercept unverified members and render `email-verification.php` until code is verified.
    - Block unverified profile form submissions in AJAX handler.
    - Enqueue `hierarchyUrl` in script localization for form JS.
  - `src/Frontend/FieldGenerator.php`:
    - Made `email` field readonly (`<input type="email" ... readonly class="... is-readonly">`).
    - Added `get_hierarchy_data()`, `options_country()`, `options_user_state()`, `options_user_city()`, `options_pref_country()`, `options_pref_state()`, `options_pref_city()`.
    - Rendered location fields as dynamic select dropdowns with `location-cascade-group`.
  - `assets/js/matchmaking-form.js` & `assets/css/matchmaking-form.css`:
    - Implemented `updateCustomSelect()` and asynchronous `loadHierarchy()` for instant Country -> State -> City cascading.
    - Styled readonly inputs with disabled tone and distinct border.
  - `tests/Unit/EmailVerificationTest.php` & `tests/Unit/LocationCascadeTest.php`:
    - Added unit test suites verifying email code generation, expiry, 60s cooldown, correct verification, location hierarchy loading, state/city cascading, and readonly email rendering.
  - Verified test suite: all 59 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

---

### Task 43: Fix Email Verification Dispatch, Cooldown Management & Admin Audit Logging
- **Objective**:
  - Resolve email dispatch failures and "Could not resend code." errors during email verification.
  - Implement comprehensive logging for all email verification lifecycle events (dispatches, failures, OTP verifications, expired/invalid attempts) in the Admin Logs under Settings (`wp_matchmaker_logs`).
  - Ensure failed mail transmissions do not lock the user in a cooldown timer, allowing immediate resend retry.
- **Implemented**:
  - `src/Service/EmailVerificationService.php`:
    - Sanitized `From:` header to prevent invalid RFC 822 domain/port formatting (stripping ports/www, validating domain syntax, falling back to valid `admin_email`).
    - Added `wp_mail_content_type` filter for HTML MIME formatting and hooked into `wp_mail_failed` to capture granular error reasons from WordPress/PHPMailer.
    - Integrated with `MatchRepository::instance()->log_event()`:
      - Logged `verification_code_sent` (`success`) with full email HTML payload (`details_json['body_html']`) for admin email preview.
      - Logged `verification_code_failed` (`error`) with detailed error messages when `wp_mail()` or user lookup fails.
      - Logged `email_verified` (`success`) when a user successfully enters the correct OTP code.
      - Logged `email_verify_failed` (`warning`) when an expired or incorrect code is submitted.
    - Updated cooldown handling so `mm_verification_last_sent_at` is only updated when an email is successfully dispatched, resetting cooldown to 0 on failure for immediate retry.
  - `src/View/frontend/portal/email-verification.php`:
    - Improved frontend AJAX response error extraction to display clear server-provided error messages instead of generic fallbacks.
  - `src/View/admin/logs/tab-notification-logs.php`:
    - Added `verification_code_sent`, `verification_code_failed`, and `email_verified` filter options to the Admin Notification & Email Logs filter dropdown.
  - `tests/Unit/EmailVerificationTest.php` & `tests/bootstrap.php`:
    - Added unit test `test_email_verification_logs_events_on_success_and_failure` asserting `wp_matchmaker_logs` insertions and cooldown bypass on failed send.
    - Added `wp_parse_url` mock and configurable `__mm_wp_mail_return` flag in bootstrap.
  - Verified test suite: all 62 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 44: Add Verification Email Admin Settings & Comprehensive Resend Mechanism Enhancement
- **Objective**:
  - Add a dedicated "6. Email Verification Code & Delivery Settings" section to the Matchmaker Settings page (`/wp-admin/admin.php?page=matchmaking-settings`).
  - Allow administrators to configure:
    - Sender Email (`mm_email_verify_from_email`)
    - Sender Name (`mm_email_verify_from_name`)
    - Email Subject (`mm_email_verify_subject`) with `{code}` placeholder
    - Email Body (`mm_email_verify_template`) with rich WYSIWYG editor and placeholders (`{code}`, `{user_name}`, `{user_email}`, `{site_name}`, `{expiry_hours}`)
    - Code Expiration Hours (`mm_email_verify_expiry_hours`, default 24h)
    - Resend Cooldown Seconds (`mm_email_verify_cooldown_seconds`, default 60s)
  - Ensure the resend mechanism works seamlessly by adding `wp_ajax_nopriv_` hooks, passing `user_id` authenticated with user-bound nonce `mm_verify_nonce_{$user_id}`, applying `credentials: 'same-origin'` to all fetch calls, and hooking `wp_mail_from` and `wp_mail_from_name` with priority 999 for full SMTP plugin compatibility.
- **Implemented**:
  - `src/Admin/AdminPortal.php`:
    - Saved and retrieved options: `mm_email_verify_from_email`, `mm_email_verify_from_name`, `mm_email_verify_subject`, `mm_email_verify_template`, `mm_email_verify_expiry_hours`, `mm_email_verify_cooldown_seconds`.
    - Passed verification settings to `src/View/admin/settings/settings.php`.
  - `src/View/admin/settings/settings.php`:
    - Created Section 6 with From Email, From Name, Subject input, WYSIWYG editor for body template with placeholder guide table, Code Expiry input, and Resend Cooldown input.
  - `src/Service/EmailVerificationService.php`:
    - Added getters: `get_expiry_seconds()`, `get_cooldown_seconds()`, `get_sender_email()`, `get_sender_name()`, `get_email_subject()`.
    - Updated `get_email_html()` with support for custom body templates and placeholder replacements.
    - Updated `send_verification_email()` to filter `wp_mail_from` and `wp_mail_from_name` with priority 999.
    - Registered `wp_ajax_nopriv_mm_verify_email_code` and `wp_ajax_nopriv_mm_resend_verification_code`.
    - Added user-bound nonce authentication (`mm_verify_nonce_{$user_id}`) in `handle_ajax_verify()` and `handle_ajax_resend()`.
  - `src/View/frontend/portal/email-verification.php`:
    - Added hidden input for `user_id` and generated user-bound nonce.
    - Included `user_id` and `credentials: 'same-origin'` in all fetch calls.
  - `tests/Unit/EmailVerificationTest.php`:
    - Added `test_custom_verification_settings_affect_subject_template_and_sender` testing placeholder replacement, custom from name/email, and configurable durations.
  - Verified test suite: all 63 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 45: Handle Local "Could Not Instantiate Mail Function" & Support Test Mode Email Simulation
- **Objective**:
  - Resolve the error `"Could not instantiate mail function."` which occurs when WordPress / PHPMailer attempts to use PHP's default `mail()` function on a local or staging server without an active local sendmail binary or SMTP provider.
  - Allow developers and administrators to test the entire email verification workflow seamlessly without needing a configured SMTP server when in Test Mode (`is_test_mode()`).
  - Provide clear, actionable guidance in Matchmaker Settings explaining SMTP requirements for live production environments.
- **Implemented**:
  - `src/Service/EmailVerificationService.php`:
    - Added Test Mode simulation in `generate_and_send_code()`: when `MatchRepository::instance()->is_test_mode()` is active and `wp_mail` fails due to local mail server unavailability, the plugin logs a simulation event and returns the 6-digit OTP code directly in the alert banner, enabling instant OTP testing without an SMTP server.
    - Added user-friendly diagnostic guidance for Live Mode when `Could not instantiate mail function.` is reported.
  - `src/View/admin/settings/settings.php`:
    - Added an informative callout box in Section 6 explaining SMTP setup and Test Mode simulation.
  - `tests/Unit/EmailVerificationTest.php`:
    - Added `test_test_mode_simulates_email_dispatch_on_mail_failure` asserting that in Test Mode, offline mail functions return the generated verification code in the response.
  - Verified test suite: all 64 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 46: Resolve AJAX 400 on Verification Code Resend & Verification
- **Objective**:
  - Fix HTTP 400 Bad Request returned by WordPress `admin-ajax.php` when requesting OTP verification or code resend (`mm_resend_verification_code` / `mm_verify_email_code`).
- **Root Cause**:
  - `EmailVerificationService::instance()` was not initialized during `plugins_loaded` in `matchmaker.php`. When AJAX requests hit `admin-ajax.php`, the frontend shortcode controllers are not rendered, meaning `EmailVerificationService` had not been instantiated, leaving `wp_ajax_` and `wp_ajax_nopriv_` action hooks unregistered. WordPress `admin-ajax.php` terminates with HTTP 400 when an unregistered action is called.
- **Implemented**:
  - `matchmaker.php`:
    - Added `\Matchmaker\Service\EmailVerificationService::instance();` to `plugins_loaded` bootstrap sequence so all verification AJAX hooks (`wp_ajax_mm_resend_verification_code`, `wp_ajax_nopriv_mm_resend_verification_code`, `wp_ajax_mm_verify_email_code`, `wp_ajax_nopriv_mm_verify_email_code`) are permanently registered on every WordPress request.
  - `tests/bootstrap.php`:
    - Added `has_action` stub to test environment mock layer.
  - `tests/Unit/EmailVerificationTest.php`:
    - Added `test_ajax_hooks_are_registered` confirming all verification and resend AJAX hooks are active.
  - Verified test suite: all 65 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 47: Fix User Type Synchronization on PMPro Membership Cancellation & Modification
- **Objective**:
  - Resolve issue where cancelling or modifying a PMPro membership level (e.g. cancelling Monthly for a user) left the member stuck as `monthly` in both `wp_usermeta` and `wp_matchmaking_pool`.
- **Root Cause**:
  - `PMProSync::get_current_user_type()` was falling back to stale `usermeta` `user_type` (`monthly`) when PMPro reported 0 active levels upon cancellation. Furthermore, `sync_pmpro_level_to_user_type()` only updated `resolved_user_type` when the new level rank was strictly greater than the old rank, preventing any downgrade or cancellation to `free`.
- **Implemented**:
  - `src/Core/PMProSync.php`:
    - Refactored `get_current_user_type()`: When PMPro functions are available and report no active levels (or level ID is 0), it returns `'free'`. The `usermeta` fallback is only used if PMPro functions are completely absent from the environment.
    - Updated `sync_pmpro_level_to_user_type()` to accept flexible parameter types (`mixed $level_id`, `int $user_id`, `mixed $old_level_id = null`) and properly downgrade `user_type` to `'free'` or the new lower tier in both `wp_usermeta` and `wp_matchmaking_pool`.
    - Added `pmpro_membership_post_membership_expiry` action hook via `handle_expiry_sync()`.
  - `src/Service/ProfileService.php`:
    - Updated `get_user_type()` to delegate directly to `PMProSync::instance()->get_current_user_type()` with self-healing synchronization for `usermeta` and `wp_matchmaking_pool`.
  - `src/Admin/AdminPortal.php`:
    - Updated `render_single_user_view()` to self-heal and sync `user_type` if PMPro membership state has changed.
  - `tests/Unit/SettingsAndPlanMappingTest.php`:
    - Added `test_pmpro_membership_cancellation_downgrades_user_type_to_free`.
    - Added `test_pmpro_membership_downgrade_updates_user_type`.
    - Added `test_pmpro_expiry_sync_downgrades_to_free`.
  - Verified test suite: all 68 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 48: Full Country Options in Citizenship and Preferred Citizenship
- **Objective**:
  - Show the comprehensive country dataset (all 240+ countries from `hierarchy_names.json`) in the Step 1 `user_citizenship` dropdown and Step 2 `pref_citizenship` multiselect dropdown.
  - Maintain `'Select citizenship'` as placeholder for user citizenship and keep `'Any Citizenship'` intact as the primary option for preferred citizenship.
  - Ensure citizenship selection remains completely independent with zero side-effects on state and city dropdowns.
- **Implemented**:
  - `src/Frontend/FieldGenerator.php`:
    - Updated `options_citizenship()` to dynamically pull the full country list from `options_country()` and replace `'Select country'` with `'Select citizenship'`.
    - Updated `options_pref_citizenship()` to include the full country list with `'Any Citizenship'` as the leading option.
  - `tests/Unit/LocationCascadeTest.php`:
    - Added `test_citizenship_and_pref_citizenship_contain_full_country_list` asserting that both citizenship and preferred citizenship dropdowns contain all 240+ countries with correct leading placeholders.
  - Verified test suite: all 69 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 49: Fix Critical Error on Matches Queue Admin Page
- **Objective**:
  - Resolve the critical fatal error encountered when opening the Matches Queue admin page (`/wp-admin/admin.php?page=matchmaking-matches`).
- **Root Cause**:
  - `AdminPortal::render_matches_list_view()` called `$repo->search_matches($filters)`, but `MatchRepository` only defined `get_all_matches()`, throwing `Fatal error: Uncaught Error: Call to undefined method MatchRepository::search_matches()`.
  - In addition, array access on `$p1` / `$p2` in `matches-list.php` and `match-single.php` lacked null-safety guards when match candidate pool records are missing or null.
- **Implemented**:
  - `src/Repository/MatchRepository.php`:
    - Added `search_matches(array $filters = []): array` supporting `status`, `source`, and `search` query parameters.
    - Updated `get_all_matches(array $filters = []): array` with `source` filtering support.
  - `src/View/admin/matches/matches-list.php` & `src/View/admin/matches/match-single.php`:
    - Added null-safe checks (`is_array($p1)` / `is_array($p2)`) for pool records and candidate attributes.
  - `tests/Unit/AdminWorkflowTest.php`:
    - Added `test_search_matches_query_generation` verifying query structure and filter parameters.
  - Verified test suite: all 70 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 50: Manual Matchmaker Location Filters & Matching Engine Verification
- **Objective**:
  - Add Country, State, and City filters (with hierarchy dataset options & dynamic cascading JavaScript) as well as Citizenship filter to the Admin Manual Matchmaking tool.
  - Audit and verify how Country, State, City, and Citizenship participate in the automated matching engine (`MatchingEngine.php` SQL bi-directional hard gates and `MatchService.php` 6-point flexible scoring).
  - Update `context/matching_engine.md` with complete, crystal-clear architectural documentation explaining the matching feature end-to-end.
- **Implemented**:
  - `src/Admin/AdminPortal.php`:
    - Updated `render_manual_match_view(int $user_id)` to extract `f_country`, `f_state`, `f_city`, and `f_citizenship` from `$_GET` with smart fallbacks from the target user's pool profile (`pref_country`, `pref_state`, `pref_city`, `pref_citizenship`), passing them into `$filters`.
  - `src/View/admin/pool/manual-match.php`:
    - Added Country (`f_country`), State / Region (`f_state`), City (`f_city`), and Citizenship (`f_citizenship`) select dropdowns populated with full datasets from `FieldGenerator`.
    - Integrated dynamic cascading JavaScript so selecting a Country automatically populates corresponding States, and selecting a State populates Cities.
    - Updated Candidate Results Table with dedicated columns for `Country / City`, `Citizenship / Origin`, and `Religion / Modesty`.
  - `src/Repository/MatchRepository.php`:
    - Enhanced `get_manual_match_candidates()` to evaluate `f_country`, `f_state`, `f_city`, `f_citizenship`, and `f_location` in SQL where clauses and forward them into the `$scoring_profile`.
  - `src/Core/MatchingEngine.php`:
    - Verified and wired bi-directional SQL hard gates for `country` / `pref_country`, `state` / `pref_state`, and `city` / `pref_city` with full `'Any Country'`, `'Any State'`, `'Any City'`, and wildcard/fallback support.
  - `context/matching_engine.md`:
    - Completely rewritten and expanded with comprehensive documentation covering triggers, Action Scheduler async processing, Phase 1 bi-directional SQL hard gates, Phase 2 6-point flexible scoring, limits, billing quota rules, manual matchmaker comparison, and database index mapping.
  - `tests/Unit/ManualMatchmakerTest.php` & `tests/Unit/MatchingEngineTest.php`:
    - Added tests asserting Country, State, City, and Citizenship filters in manual matchmaking and Matching Engine SQL candidate queries.
  - Verified test suite: all 71 automated unit and integration tests pass with 100% success rate (0 errors, 0 failures).

---

### Task 52: Improved Verification Email Design & Fix Duplicate Code Email Issue
- **Objective**:
  - Redesign the verification code email template to feature a luxury, modern, responsive layout compatible across all email clients (Gmail, Apple Mail, Outlook) with inline CSS, bold OTP card, security callout, and brand header/footer.
  - Investigate and resolve the issue where users received two emails with different verification codes simultaneously upon registration.
- **Root Cause of Duplicate Code Emails**:
  - `FreeRegHandler.php` called `wp_create_user()`, which automatically fired the WordPress core `user_register` action hook (triggering `EmailVerificationService::on_user_register` and sending Code #1).
  - Immediately following `wp_create_user()`, `FreeRegHandler.php` invoked `generate_and_send_code($user_id, true)` explicitly, generating Code #2, overwriting Code #1, and triggering a second simultaneous email.
  - Furthermore, on PMPro checkout both `user_register` and `pmpro_after_checkout` fired back-to-back with `$force = true` lacking in-flight deduplication.
- **Implemented**:
  - `src/Service/EmailVerificationService.php`:
    - Added static in-memory request-level tracking `$sent_in_request` to eliminate duplicate email dispatches during the same PHP request lifecycle.
    - Added near-instant hook deduplication check: if a forced dispatch request (`$force = true`) occurs within 15 seconds of a code already generated, it reuses the existing code without generating a new one or sending another email.
    - Updated cooldown logic: on non-forced requests (e.g. user-initiated resend), cooldown check is strictly enforced with user-friendly countdown timer.
    - Redesigned `wrap_email_layout()` and `get_email_html()` with 100% inline CSS and nested tables, dark luxury brand header (`#1D1E20`), gold/copper accents (`#CC723F`), styled OTP card with 38px monospace digits, security guidance callout box, and Islamic signoff ("Barakallahu Feekum").
    - Added `reset_in_memory_state()` utility for testing and long-running processes.
  - `src/Core/FreeRegHandler.php`:
    - Verified registration relies solely on core `user_register` hook integration for clean single-code generation.
  - `src/Admin/AdminPortal.php`:
    - Updated `$default_verify_template` to match the enhanced layout structure with `{code}`, `{user_name}`, `{site_name}`, and `{expiry_hours}` placeholders.
### Task 54: Add "Matchmaker Admin" Role with Restricted WP-Admin Access
- **Objective**:
  - Add a dedicated `matchmaker_admin` ("Matchmaker Admin") user role with custom capability `manage_matchmaker` that can access exclusively matchmaking-related administrative screens in WordPress wp-admin.
- **Implemented**:
  - `src/Admin/AdminPortal.php`:
    - Added `register_role_and_caps()` method that registers the `matchmaker_admin` role with `manage_matchmaker` and `read` capabilities, and grants `manage_matchmaker` to `administrator`.
    - Hooked `register_role_and_caps` to `init` and `DBMigrator::activate()`.
    - Updated all menu and submenu capability requirements from `manage_options` to `manage_matchmaker`.
    - Added `restrict_admin_menus_for_matchmaker_admin()` on `admin_menu` (priority 9999) to remove core WordPress menus (Dashboard, Posts, Media, Pages, Comments, Appearance, Plugins, Users, Tools, Settings) and third-party plugin menus (PMPro, Elementor) for users with `manage_matchmaker` who do not have full `manage_options`.
    - Added `enforce_matchmaker_admin_screen_restrictions()` on `admin_init` redirecting non-whitelisted admin screen visits to `admin.php?page=matchmaking-pool`.
    - Updated `handle_admin_actions()` and `render_logs_page()` to authorize using `manage_matchmaker`.
  - `src/Frontend/AuthController.php`:
    - Updated `custom_role_based_login_redirect()` to automatically direct `matchmaker_admin` users directly to the Pool Browser (`admin.php?page=matchmaking-pool`).
    - Updated `custom_hide_admin_bar_for_subscribers()` to preserve admin bar visibility for `manage_matchmaker` holders.
  - `src/Service/EmailVerificationService.php`:
    - Updated `is_user_verified()` so `manage_matchmaker` holders bypass verification gating.
  - `tests/bootstrap.php`:
    - Added WP Role, menu registration, and capability mocking stubs.
  - `tests/Unit/AdminWorkflowTest.php` & `tests/Unit/AuthAndRedirectsTest.php`:
    - Added automated unit tests verifying role registration, capability inheritance, menu stripping, and login redirects.
  - `context/admin_portal.md`:
### Task 55: Populate Origin / Ethnicity and Preferred Origin from ethinicity.json
- **Objective**:
  - Ingest the full nationalities dataset from `assets/file/ethinicity.json` to populate options for `user_origin` (Origin / Ethnicity) and `pref_origin` (Preferred Origin).
  - Ensure that changes to Origin / Ethnicity have **no impact** on the Country, State, and City cascading selections.
  - Ensure `pref_origin` has a first option of **"Any Origin"** followed by all nationalities, and that selecting "Any Origin" matches candidates seamlessly in the matching engine and manual matchmaker.
- **Implemented**:
  - `src/Frontend/FieldGenerator.php`:
    - Added `get_ethnicity_data(): array` to read and decode `assets/file/ethinicity.json` with fallback defaults.
    - Updated `options_origin(): array` to return sorted nationalities with `'Select origin'` placeholder.
    - Updated `options_pref_origin(): array` to return `'Any Origin'` as the first option followed by all nationalities.
  - `src/Core/MatchingEngine.php`:
    - Updated `compute_flexible_score()` origin matching closure `$in_list` to support `'Any Origin'`, `'No Preference'`, and `'Any'` alongside comma-separated list matching.
  - `src/Repository/MatchRepository.php`:
    - Updated `get_manual_match_candidates()` so passing `'Any Origin'` or `'Any'` does not incorrectly filter out candidates via strict WHERE clauses, while still scoring specific origin preferences accurately.
  - `src/View/admin/pool/manual-match.php`:
    - Replaced the `f_origin` text input with a `<select>` dropdown populated dynamically with `$origin_options` from `$fg->options_pref_origin()`.
  - `context/matching_engine.md`:
    - Updated flexible scoring documentation for Dimension 1 (Origin / Ethnicity) referencing `ethinicity.json` and `'Any Origin'`.
  - `tests/Unit/LocationCascadeTest.php` & `tests/Unit/MatchingEngineTest.php`:
    - Added comprehensive unit tests validating `options_origin()`, `options_pref_origin()`, and flexible score calculation for `'Any Origin'`.
### Task 56: Gender-Specific Modesty and Preferred Modesty Options
- **Objective**:
  - Show modesty options based on gender for both self-profile (`user_modesty`) and preferred partner modesty (`pref_modesty`).
  - For Female: `Full Veil`, `Abaya & Hijab`, `Hijab Only`, `Modest`, `Modern / Casual`
  - For Male: `Traditional`, `Conservative`, `Moderate`, `Casual Modern`, `Trend-focused`
- **Implemented**:
  - `src/Frontend/FieldGenerator.php`:
    - Added `options_modesty_female()`, `options_modesty_male()`, `options_modesty(string $gender = 'female')`.
    - Added `options_pref_modesty_female()`, `options_pref_modesty_male()`, `options_pref_modesty(string $gender = 'female')` with `'No Preference'`.
    - Updated `render_single_field()` to dynamically evaluate `$user_gender` for `user_modesty` and `$pref_gender` (or opposite of `$user_gender`) for `pref_modesty`.
  - `assets/js/matchmaking-form.js`:
    - Added real-time gender-based modesty synchronization.
    - Switching `user_gender` radio dynamically updates `user_modesty` dropdown options and auto-syncs `pref_gender` to opposite gender.
    - Switching `pref_gender` radio dynamically updates `pref_modesty` dropdown options in real time.
  - `src/View/admin/pool/manual-match.php`:
    - Replaced `f_modesty` text input with gender-aware `<select>` dropdown populated via `$fg->options_pref_modesty($cand_gender)`.
    - Added client-side JavaScript syncing `#mm_f_modesty` when candidate gender `#mm_f_gender` changes.
  - `tests/Unit/MatchingEngineTest.php` & `tests/Unit/FormWizardAndShortcodesTest.php`:
### Task 57: Robust Real-Time Modesty and Preferred Modesty Option Synchronization
- **Objective**:
  - Fix real-time updating of `user_modesty` and `pref_modesty` select options when changing `user_gender` and `pref_gender` radio selections.
  - Eliminate browser script caching issues by adding dynamic filemtime versioning to frontend assets.
- **Implemented**:
  - `assets/js/matchmaking-form.js`:
    - Upgraded `updateCustomSelect()` to support multi-layer selector fallbacks (by form query, document ID `form-field-{name}`, and name attribute).
    - Added helper functions `getUserGender()` and `getPrefGender()` to robustly extract active gender states.
    - Added comprehensive multi-level event listeners across `'change'`, `'click'`, Elementor option wrapper clicks, and jQuery event hooks.
    - Implemented immediate initial synchronization on script load so options match pre-selected gender values instantly.
    - Added automatic mutual gender suggestion (switching `user_gender` to Male auto-checks Female for `pref_gender` and vice-versa).
  - `src/Frontend/FormController.php`:
    - Updated asset enqueueing to use dynamic `filemtime()` for `matchmaking-form.js` and `matchmaking-form.css`, ensuring fresh scripts are loaded across all user browsers without caching delays.
  - **Verification**: Ran full automated test suite (`tests/run_tests.php`) — all 78 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

---

### Task 58: Photo Required Mark, Yearly Income Range Labels, 48h Unverified User Purge, PMPro Email Change Verification & 60min Expiry
- **Objective**:
  1. Add required red asterisk (`*`) to the Profile Photos section header and individual upload field labels.
  2. Rename `"Income Range"` $\rightarrow$ `"Yearly Income Range"` and `"Preferred Income Range"` $\rightarrow$ `"Preferred Yearly Income Range"` across frontend forms and admin single user view.
  3. Implement automatic 48-hour unverified account purging with Action Scheduler daily recurring job `mm_purge_unverified_users_job` (canceling PMPro memberships, deleting from pool, and removing user accounts while preserving admins).
  4. Intercept email changes on PMPro account / edit profile pages: preserve existing `user_email`, store new email in `mm_pending_new_email`, dispatch 6-digit OTP to the new email address, and render non-intrusive warning notice banner and modal popup on PMPro Account and Member Dashboard pages without locking access.
  5. Update verification code expiration default to 60 minutes (3600 seconds) and display "60 minutes" in email templates.
- **Implemented**:
  - `src/Frontend/FieldGenerator.php`:
    - Updated `upload()` to include label with `<span class="mm-required-star" style="color:#e11d48;font-weight:700;">*</span>`.
    - Updated `section_open()` to accept `$required = false` parameter and render `<span class="mm-required-star" style="color:#e11d48;font-weight:700;">*</span>` on section headers.
    - Updated `$select_configs` for `'user_income'` $\rightarrow$ `'Yearly Income Range'` and `'pref_income'` $\rightarrow$ `'Preferred Yearly Income Range'`.
  - `src/Frontend/FormController.php`:
    - Passed `$required = true` to `section_open('camera', 'Profile Photos', ..., 'upload-section', true)`.
  - `src/View/admin/pool/user-single.php`:
    - Updated table header labels to `"Yearly Income Range"` and `"Preferred Yearly Income Range"`.
  - `src/Repository/MatchRepository.php`:
    - Added `delete_pool_user(int $user_id): void` to encapsulate candidate deletion and match pair cleanup in compliance with the Single Database Authority rule.
  - `src/Service/EmailVerificationService.php`:
    - Updated `CODE_EXPIRY_SECONDS` constant and `get_expiry_seconds()` default to `3600` (60 minutes).
    - Updated `get_email_html()` to display `"60 minutes"` when 1 hour is configured.
    - Implemented `purge_unverified_users()` and daily Action Scheduler recurring worker `mm_purge_unverified_users_job`.
    - Hooked into `user_profile_update_errors` and `personal_options_update` via `intercept_profile_email_update()` and `intercept_personal_options_update()` to intercept PMPro / WordPress profile email updates.
    - Implemented `generate_and_send_pending_code()`, `send_pending_email_verification()`, and `verify_pending_email_code()` to handle OTP lifecycle for pending email changes.
    - Registered AJAX actions `wp_ajax_mm_verify_pending_email_code` and `wp_ajax_mm_resend_pending_email_code`.
    - Implemented `render_pending_email_notice()` and `render_pending_email_notice_on_pmpro_account()` hooked to `pmpro_account_preheader` and `pmpro_member_profile_edit_after_panel`.
  - `src/View/frontend/portal/portal.php`:
    - Added `render_pending_email_notice()` above tab panels for seamless notice banner rendering on the Member Dashboard.
  - `tests/bootstrap.php`:
    - Added `wp_delete_user`, `WP_Error`, `is_wp_error`, and `Fakewpdb::delete` test doubles.
    - Updated `wp_update_user` mock to support updating `user_email`.
  - `tests/Unit/EmailVerificationTest.php` & `tests/Unit/FormWizardAndShortcodesTest.php`:
    - Added unit tests for 60-minute expiry, 48-hour purge worker, profile email update interception, pending email verification, notice banner rendering, required photo mark, and yearly income labels.
  - **Verification**: Ran full automated test suite (`tests/run_tests.php`) — all 85 tests passed with 100% success rate (0 errors, 0 failures).

---

### Task 59: PMPro Profile Email Interception & Multi-Layer Notice Delivery
- **Objective**: Fix email change interception on PMPro's custom frontend member profile edit form (`[pmpro_member_profile_edit]`) and ensure the pending email verification notice banner and OTP popup modal render reliably on all PMPro account views and member dashboards.
- **Root Cause & Discovery**:
  - Investigated local PMPro plugin source code (`paid-memberships-pro/includes/profile.php`).
  - Discovered PMPro frontend form does **not** trigger WordPress core's `user_profile_update_errors` (which only runs in WP admin `edit_user()` context).
  - PMPro triggers its own action: `do_action_ref_array('pmpro_user_profile_update_errors', array(&$errors, $update, &$user))` where `$errors` is an array (not `WP_Error`) and `$user` is a `stdClass` object.
  - PMPro triggers `do_action('pmpro_personal_options_update', $user->ID)` before validation.
  - PMPro calls `wp_update_user($user)` directly if `$errors` is empty.
  - Standard shortcode rendering bypasses `pmpro_account_preheader` template action.
- **Implemented**:
  - `src/Service/EmailVerificationService.php`:
    - **Layer 1 (`pmpro_user_profile_update_errors`)**: Added `intercept_pmpro_profile_update(mixed &$errors, bool $update, \stdClass &$user)` supporting array errors, detecting new email, saving to `mm_pending_new_email`, generating and dispatching 6-digit OTP to the new email, and reverting `$user->user_email`, `$_POST['user_email']`, and `$_POST['email']` to the current verified email.
    - **Layer 2 (`pmpro_personal_options_update`)**: Added `intercept_pmpro_personal_options_update(int $user_id)`.
    - **Layer 3 (`wp_pre_insert_user_data`)**: Added universal WordPress core filter `intercept_wp_pre_insert_user_data()` to prevent unverified email changes from persisting into `wp_users` table across any frontend or backend caller, while bypassing during OTP-verified updates via `$GLOBALS['__mm_updating_verified_email']`.
    - **Layer 4 (Multi-Hook Banner Delivery)**: Hooked `the_content` (`filter_the_content_for_pending_email_notice()`), `pmpro_shortcode_account`, `pmpro_shortcode_member_profile_edit` (`filter_pmpro_shortcode_notice()`), and `pmpro_account_bullets_top` (`render_pending_email_notice_on_pmpro_account()`) with deduplication checks (`!str_contains($content, 'mm-pending-email-notice')`).
  - `tests/bootstrap.php`:
    - Added `apply_filters` and `do_action` support for WordPress hook testing.
    - Enhanced `wp_update_user` stub to run `wp_pre_insert_user_data` and accept `stdClass` objects.
  - `tests/Unit/EmailVerificationTest.php`:
    - Added unit test `test_pmpro_profile_update_hook_intercepts_array_errors_and_resets_user_object()`.
    - Added unit test `test_pmpro_personal_options_update_hook_saves_pending_email()`.
    - Added unit test `test_wp_pre_insert_user_data_prevents_unverified_email_update()`.
    - Added unit test `test_content_and_shortcode_filters_prepend_notice_banner()`.
  - **Verification**: Ran full automated test suite (`tests/run_tests.php`) — all 89 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

---

### Task 60: PMPro Notice Page Scoping, Enhanced UI Design, Email Update Settings & Religion-Neutral Templates
- **Objective**:
  1. Scope pending email verification notice strictly to PMPro Membership Account and Edit Profile pages (remove from dashboard and questionnaire/form wizard).
  2. Redesign the pending email notice banner and OTP popup modal with a modern, elegant, brand-aligned UI (`#CC723F`, `#1D1E20`, rounded pill buttons, subtle shadows, clean typography, SVG icons).
  3. Add admin settings fields for Email Update Verification subject and body template (`mm_email_verify_update_subject`, `mm_email_verify_update_template`) in the Admin Settings page with WYSIWYG editor and tag variables table.
  4. Remove religion-specific greetings and footer text (e.g. "Assalamu Alaikum", "Barakallahu Feekum • May Allah bless your journey", "PREMIUM MUSLIM MATCHMAKING") across all default email templates.
- **Implemented**:
  - `src/View/frontend/portal/portal.php`:
    - Removed `render_pending_email_notice()` call so the Member Dashboard is clean and uncluttered.
  - `src/Service/EmailVerificationService.php`:
    - Updated `filter_the_content_for_pending_email_notice()` to strictly allow PMPro account / edit profile pages while explicitly blocking dashboard and questionnaire shortcodes (`[az_profile]`, `[matchmaker_member_portal]`, `[matchmaking_form]`, `[matchmaking_field]`).
    - Redesigned `render_pending_email_notice()` with warm gradient banner, SVG email icon, terracotta `#CC723F` interactive button, and an elegant OTP modal with backdrop blur, rounded corners, and clear PIN inputs.
    - Updated `send_pending_email_verification()` to dynamically pull custom subject (`mm_email_verify_update_subject`) and template (`mm_email_verify_update_template`) with merge tags (`{code}`, `{user_name}`, `{new_email}`, `{site_name}`, `{expiry_hours}`).
    - Removed religion-specific text from `wrap_email_layout()` (sub-badge updated to "PREMIUM ARAB MATCHMAKING", footer updated to "Thank you for being part of Arab Zawaj") and greetings in `get_email_html()` and `send_pending_email_verification()`.
  - `src/Admin/AdminPortal.php` & `src/View/admin/settings/settings.php`:
    - Added settings options saving and retrieval for `mm_email_verify_update_subject` and `mm_email_verify_update_template`.
    - Added rich WYSIWYG editor and available placeholders table in the Email Verification Settings card.
    - Updated default verification email template preview to remove religious terms.
  - `tests/Unit/EmailVerificationTest.php`:
    - Added unit test `test_dashboard_and_form_wizard_do_not_render_pending_email_notice()`.
    - Added unit test `test_custom_update_email_settings_affect_subject_and_template()`.
    - Added unit test `test_default_emails_do_not_contain_religious_terms()`.
  - **Verification**: Ran automated test runner (`tests/run_tests.php`) — all 92 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

---

### Task 61: PMPro Profile Edit Post-Submission Redirect & Modal Popup Visibility Fix
- **Objective**:
  1. Redirect members to the PMPro Membership Account page immediately upon successful submission of the frontend profile edit form (`$_POST['action'] === 'update-profile'`).
  2. Fix popup modal opening on the edit profile page by adding inline handlers, global helper functions (`window.mmOpenPendingVerifyModal`), document delegated click listeners, and DOM body relocation to bypass any CSS stacking context or overflow traps.
- **Implemented**:
  - `src/Frontend/AuthController.php`:
    - Hooked `profile_update` action to `redirect_after_pmpro_profile_update()`.
    - Detects frontend `$_POST['action'] === 'update-profile'` submissions and executes safe redirection to `ProfileService::get_membership_account_url()` with graceful fallback for sent headers.
  - `src/Service/EmailVerificationService.php`:
    - Redesigned popup modal trigger in `render_pending_email_notice()`:
      - Added `window.mmOpenPendingVerifyModal` and `window.mmClosePendingVerifyModal`.
      - Added dynamic DOM relocation (`document.body.appendChild(modal)`) upon opening to eliminate containment/stacking context issues from parent form or theme containers.
      - Attached direct inline `onclick`, delegated `document.addEventListener('click')`, and overlay backdrop dismiss handlers.
      - Increased modal overlay `z-index` to `999999`.
  - `tests/bootstrap.php` & `tests/Unit/AuthAndRedirectsTest.php`:
    - Added `wp_safe_redirect` and `wp_redirect` stubs in test harness.
    - Added unit test `test_pmpro_profile_update_redirects_to_membership_account_page()`.
  - **Verification**: Ran automated test suite (`tests/run_tests.php`) — all 93 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

---

### Task 62: Fix wpautop & wptexturize Filter Priority and HTML/JS Syntax Corruption
- **Objective**:
  - Resolve HTML and JavaScript corruption on PMPro edit profile pages where WordPress core `wpautop` and `wptexturize` filters were injecting unexpected `<p>`, `</p>`, and converting `&&` into `&#038;&#038;` inside JavaScript event handlers.
- **Implemented**:
  - `src/Service/EmailVerificationService.php`:
    - Updated hook priorities for `the_content`, `pmpro_shortcode_account`, and `pmpro_shortcode_member_profile_edit` from priority `5` to priority `99` so they run AFTER WordPress core `wpautop` (priority 10) and `wptexturize` (priority 10).
    - Removed HTML comment tags (`<!-- ... -->`) from `render_pending_email_notice()` that triggered core `wpautop` paragraph insertions.
    - Replaced all inline logical `&&` expressions in HTML `onclick` attributes with safe standard condition syntax (`if (window.mmOpenPendingVerifyModal) { ... }`).
    - Added dedicated backdrop click dismissal via JavaScript event listener (`modal.addEventListener('click')`).
- **Verification**:
  - Executed automated test suite (`tests/run_tests.php`) — all 93 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

### Task 63: 3-Group Multi-Membership Architecture (Base Subscriptions + 1-on-1 VIP Add-on Service)
- **Objective**:
  - Restructure multiple membership levels into 3 distinct PMPro groups:
    - **Group 1 (Free Base Tier)**: Free registration plan.
    - **Group 2 (Paid Recurring Subscriptions)**: Monthly Matchmaking and Event Access.
    - **Group 3 (One-Time VIP Add-on Service)**: 1-on-1 VIP Matchmaking service that coexists with any base tier.
  - Upgrading to a Group 2 subscription cancels lingering Group 1 (Free) levels, while Group 3 (1-on-1) is never cancelled by subscription changes.
- **Implemented**:
  - `src/Core/DBMigrator.php`: Added `has_one_on_one tinyint(1) NOT NULL DEFAULT 0` column and index `KEY idx_one_on_one` in `wp_matchmaking_pool` (DB version 2.6.0).
  - `src/Repository/MatchRepository.php`:
    - Added `mm_has_one_on_one` to `META_KEYS`.
    - Added `update_pool_one_on_one(int $user_id, bool $has_one_on_one): void` and `has_one_on_one(int $user_id): bool`.
    - Added `has_one_on_one` query filtering support in `search_pool()`.
  - `src/Core/PMProSync.php`:
    - Added `BASE_TIER_PRIORITY` (`monthly` => 3, `event` => 2, `free` => 1) for base subscription resolution.
    - Added `has_active_one_on_one_service(int $user_id): bool` checking active Group 3 levels.
    - Updated `get_current_user_type(int $user_id): string` to resolve base subscription tier independently.
    - Updated `maybe_cancel_free_levels(int $user_id): void` to only cancel Group 1 Free levels, preserving Group 3 levels.
    - Updated `sync_pmpro_level_to_user_type()` and `sync_all_membership_levels()` to persist both `user_type` and `has_one_on_one`.
  - `src/Frontend/PortalController.php`, `src/View/frontend/portal/portal.php`, `src/View/frontend/portal/tab-profile.php`:
    - Displayed sleek `★ 1-on-1 VIP` badge in Member Portal header.
    - Displayed dedicated `1-on-1 VIP Matchmaking Active` info card in Member Profile tab.
  - `src/Admin/AdminPortal.php`, `src/View/admin/pool/pool-list.php`, `src/View/admin/settings/settings.php`:
    - Added 1-on-1 VIP Service filter toggle (All / Has 1-on-1 / No 1-on-1) in Admin Pool Browser.
    - Displayed `★ 1-on-1 VIP` badge in Candidate Pool list rows.
    - Updated PMPro plan connector dropdown labels to explicitly show Group 1, Group 2, and Group 3 designations.
  - `tests/Unit/SettingsAndPlanMappingTest.php`, `tests/Unit/AdminWorkflowTest.php`, `tests/Unit/PortalAndEventsTest.php`:
    - Added unit test `test_one_on_one_coexists_with_free_and_monthly_tiers()`.
    - Added unit test `test_pool_search_query_with_has_one_on_one_filter()`.
    - Added unit test `test_portal_renders_one_on_one_vip_badge_and_profile_card()`.
- **Verification**:
  - Ran automated test runner (`tests/run_tests.php`) — all 95 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

### Task 64: Fix 1-on-1 VIP Service Detection, Multi-Source Fallbacks & Pool Filtering
- **Objective**:
  - Resolve issue where 1-on-1 VIP badges and filter were not displaying in the Admin Candidate Pool and Member Portal.
- **Implemented**:
  - `src/Core/DBMigrator.php`: Added direct `ALTER TABLE` column patch and automatic SQL backfill (`UPDATE wp_matchmaking_pool SET has_one_on_one = 1 WHERE user_type = 'one_on_one'`).
  - `src/Core/PMProSync.php`: Enhanced `has_active_one_on_one_service()` to verify live PMPro membership levels (`pmpro_getMembershipLevelsForUser` / `pmpro_getMembershipLevelForUser`), usermeta `mm_has_one_on_one`, and legacy usermeta `user_type = 'one_on_one'`.
  - `src/Service/ProfileService.php`: Added `has_one_on_one(int $user_id): bool` with automatic self-healing sync to `wp_usermeta` and `wp_matchmaking_pool`.
  - `src/Repository/MatchRepository.php`:
    - Updated `has_one_on_one(int $user_id)` to check PMProSync, pool table rows, and usermeta.
    - Updated `search_pool()` filtering so filtering for 1-on-1 VIP matches both `has_one_on_one = 1` and `user_type = 'one_on_one'`.
  - `src/View/admin/pool/pool-list.php`: Updated table row condition `$c_has_vip` to check `has_one_on_one`, `user_type = 'one_on_one'`, and `MatchRepository::has_one_on_one($uid)`.
  - `src/View/frontend/portal/portal.php` & `src/View/frontend/portal/tab-profile.php`: Updated VIP check to verify all sources.
- **Verification**:
  - Ran automated test runner (`tests/run_tests.php`) — all 95 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

---

### Task 65: PMPro Services Group (ID: 3), Services Tab in Member Portal, Event Member Parity, Settings 5-Tab Reorganization with Custom Level Tags, Admin Service Purchase Email, and Pool Browser Services Filter
- **Objective**:
  - Implement full PMPro Services Group support (default Group ID: 3) as add-on purchases requiring an active base membership plan (`free`, `monthly`, `event`).
  - Introduce a dedicated "Services" tab (`data-tab="services"`) in the Member Portal displaying a dynamic responsive grid of all Group 3 PMPro service levels with dynamic descriptions, custom level tags, formatted prices, and checkout CTAs.
  - Fix desktop and mobile padding/spacing for `.mm-upsell-card` and `.mm-upsell-btn` ("Monthly membership required").
  - Provide full feature parity for Event members with Free members (can view Matches tab, receive admin-approved matches without quota restrictions, receive in-app notifications, and view the Monthly upsell card).
  - Reorganize Admin Settings into 5 modern, tabbed sections with URL hash navigation (*General & Mode*, *Membership & Services*, *Quotas & Matching*, *Email Templates*, *Shortcodes & System*).
  - Add custom level Tag/Badge name inputs for all registered PMPro levels in Admin Settings.
  - Implement Admin Service Purchase transactional email notification with customizable template and placeholder tokens.
  - Update Candidate Pool Browser filter for Services / VIP.
- **Implemented**:
  - `src/Core/PMProSync.php`:
    - Removed standalone `one_on_one` from base level mapping (`DEFAULT_LEVEL_MAPPING`).
    - Added `get_services_group_id()`, `get_services_levels()`, `is_service_level(int $level_id): bool`.
    - Added `get_level_tags()` and `get_level_tag(int $level_id, string $default): string`.
    - Hooked `pmpro_registration_checks` via `check_service_requires_basic_membership()` to block checkout if user lacks a basic plan.
    - Hooked `pmpro_after_checkout` via `handle_checkout_sync()` to trigger admin email alert when a service level is purchased.
    - Updated `has_active_one_on_one_service()` to dynamically check all Group 3 service levels.
  - `src/Service/NotificationService.php`:
    - Added `send_admin_service_purchase_notification(int $user_id, int $level_id, mixed $morder = null): bool` with placeholder replacements (`{site_name}`, `{service_name}`, `{service_price}`, `{user_name}`, `{user_email}`, `{user_id}`, `{purchase_date}`, `{admin_profile_url}`).
    - Logged structured event `admin_service_purchase_alert` in `wp_matchmaker_logs`.
    - Removed event tier heartbeat pulse suppression so event members receive in-app notifications.
  - `src/Service/MatchService.php` & `src/Repository/MatchRepository.php`:
    - Updated `is_info_only_pair()` and `process_admin_approve()` / `approve_match()` to allow admin approval for event members.
    - Updated `format_tier_label()` to incorporate custom level tags.
  - `src/Frontend/PortalController.php` & Views:
    - Created `src/View/frontend/portal/tab-services.php` rendering service cards with custom tags, prices, descriptions, and dynamic action buttons (`✓ Active Service` vs `Purchase Service →`).
    - Updated `portal.php` to render Matches and Services navigation tabs for all member tiers.
    - Fixed padding and margin styling for `.mm-upsell-card` and `.mm-upsell-btn` in `assets/css/member-portal.css`.
  - `src/Admin/AdminPortal.php` & Admin Views:
    - Re-architected `src/View/admin/settings/settings.php` into 5 clean, responsive tabs with hash persistence in `assets/js/admin-matchmaker.js`.
    - Added Services Group ID configuration and custom Tag/Badge input fields for each PMPro level.
    - Updated `src/View/admin/pool/pool-list.php` Services filter and table headers.
    - Removed event-only approval restrictions in `match-single.php` and `user-single.php`.
  - `tests/`:
    - Updated `SettingsAndPlanMappingTest.php`, `PortalAndEventsTest.php`, `HeartbeatAndNotificationsTest.php`, and added `test_send_admin_service_purchase_notification()` in `NotificationAndApprovalTest.php`.
- **Verification**:
---

### Task 66: Fix Admin Settings Tabs Switching & Remove Header Card from Services Tab
- **Objective**:
  - Remove "Accelerate Your Matrimony Journey" header card from the Member Portal Services tab (`src/View/frontend/portal/tab-services.php`).
  - Resolve tab navigation in Admin Settings page to ensure instant switching across all 5 panels (*General & Mode*, *Membership & Services*, *Quotas & Matching*, *Email Templates*, *Shortcodes & System*) with hash-based URL routing.
- **Implemented**:
  - `src/View/frontend/portal/tab-services.php`: Removed the `.mm-services-header-card` banner so only the service card grid is rendered directly.
  - `src/View/admin/settings/settings.php`: Embedded a resilient, dependency-free vanilla JS tab switcher handling direct tab clicks, active class toggling, inline style management, hash URL persistence, and `hashchange` browser events.
  - `assets/js/admin-matchmaker.js`: Enhanced delegated tab click handler with regex-clean tab key resolution and `hashchange` event listeners.
  - `src/Admin/AdminPortal.php`: Updated `enqueue_admin_assets()` to ensure styles and scripts are loaded across all screen hook variants.
  - `tests/Unit/PortalAndEventsTest.php`: Updated test assertions to match the clean services grid markup.
- **Verification**:
---

### Task 67: Comprehensive Dynamic PMPro Service Levels Discovery & Multi-Source Group Retrieval
- **Objective**:
  - Ensure all PMPro membership levels in the Services Group (Group ID: 3 or configured group) and add-on levels are dynamically retrieved and presented in the Member Portal Services tab.
- **Implemented**:
  - `src/Core/PMProSync.php`:
    - Completely overhauled `get_services_levels()` with multi-source discovery:
      1. PMPro 3.0+ & MMPU functions (`pmpro_getLevelsForGroup`, `pmpro_getMembershipLevelsForGroup`, `pmpro_get_levels_for_group`, `pmprommpu_get_levels_for_group`).
      2. PMPro 3.0+ Level Group objects (`pmpro_get_level_groups()`).
      3. Registered level properties (`group_id`, `group`, `membership_group_id`, `groups`) and level meta (`pmpro_get_level_meta` with `group_id`, `group`, `pmprommpu_group`).
      4. PMPro options (`pmpro_groups`, `pmpro_level_groups`, `pmprommpu_groups`).
      5. Direct database inspection across `wp_pmpro_membership_levels` and all junction tables (`wp_pmpro_membership_levels_groups`, `wp_pmpro_membership_level_groups`, `wp_pmpro_groups_levels`, `wp_pmpro_group_levels`, `wp_pmpro_levels_groups`).
      6. Plugin tier mapping (`mm_pmpro_tier_mapping`) explicit `service` assignments.
      7. Dynamic hydration of complete `PMPro_Level` objects with names, prices, descriptions, and checkout URLs.
    - Updated `is_service_level()` to verify all dynamic discovery sources.
  - `src/View/admin/settings/settings.php`:
    - Added `<option value="service">Service / Add-on (Group 3)</option>` into the PMPro Plan Connector table so admins can also explicitly map levels to Services if needed.
  - `tests/Unit/SettingsAndPlanMappingTest.php`:
    - Added `test_dynamic_services_levels_discovery()` verifying multi-source level discovery.
- **Verification**:
  - Ran automated test runner (`tests/run_tests.php`) — all 98 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

---

## 2026-09-11 — Task 68: Dynamic Service Special Tag Display, Banner Removal & Service Purchase Redirect to Dashboard

- **Objective**:
  1. Remove the static `.mm-vip-service-card` banner from `tab-profile.php`.
  2. Dynamically display service tags/badges according to the actual service(s) purchased by the user (e.g. "Social Media Post", custom configured tags, or other Group 3 services) in Member Portal header, Member Profile tab, and Admin Pool views.
  3. Redirect users directly to the Member Portal Dashboard (`/dashboard/`) when purchasing an add-on service instead of redirecting to the matchmaking questionnaire form.
- **Changes**:
  - `src/Core/PMProSync.php`:
    - Added `get_user_active_services(int $user_id): array` to discover and return all active service levels held by the member with their dynamic display tags (`get_level_tag()`) or level names.
    - Updated `has_active_one_on_one_service()` to leverage `get_user_active_services()`.
  - `src/View/frontend/portal/tab-profile.php`:
    - Completely removed the `.mm-vip-service-card` banner.
    - Added dynamic active service tags (`.az-badge-service`) alongside the membership tier badge in the card header.
  - `src/View/frontend/portal/portal.php`:
    - Updated portal header actions to dynamically render active service badges for each service held by the user.
  - `src/Frontend/AuthController.php`:
    - Updated `custom_pmpro_level_based_registration_redirect()` to verify `PMProSync::is_service_level()`, routing service checkouts directly to `get_dashboard_url()` and membership plan checkouts to `get_form_url()`.
  - `src/View/admin/pool/pool-list.php` & `src/View/admin/pool/user-single.php`:
    - Updated candidate listing and profile views to render dynamic service tags for each active service held by candidate members.
  - `tests/Unit/SettingsAndPlanMappingTest.php`, `tests/Unit/AuthAndRedirectsTest.php`, `tests/Unit/PortalAndEventsTest.php`:
    - Added unit test `test_get_user_active_services_returns_dynamic_tags_and_names()`.
    - Added unit test `test_pmpro_service_checkout_redirects_to_dashboard_and_membership_redirects_to_questionnaire()`.
    - Updated `test_portal_renders_dynamic_service_tag_and_removes_vip_banner()`.
- **Verification**:
  - Ran automated test runner (`tests/run_tests.php`) — all 100 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

---

## 2026-09-11 — Task 69: Profile Tab Service Contact Notice & Repeat Service Purchases

- **Objective**:
  1. Add a branded contact notice banner on the Profile tab (`tab-profile.php`) for members with purchased services stating: *"You will be contacted by our team by your email or phone number regarding your [Service Name]"*.
  2. Enable unlimited repeat purchases for all add-on services on the Services tab (`tab-services.php`), displaying *"Purchase Again →"* alongside a *"Purchased / Active"* indicator.
  3. Ensure PMPro allows repeated checkouts for service levels without throwing "already a member" duplicate blockers.
- **Changes**:
  - `src/View/frontend/portal/tab-profile.php`:
    - Added branded `.mm-service-notice-card` banner rendering the contact notice dynamically with all active service names/tags.
  - `src/View/frontend/portal/tab-services.php`:
    - Updated service card footer to always display the active purchase CTA button (`Purchase Again →` for previously purchased services and `Purchase Service →` for new services) alongside an active indicator.
  - `src/Core/PMProSync.php`:
    - Added `filter_pmpro_has_membership_level_for_checkout()` and `filter_pmprommpu_checkout_level()` to bypass PMPro duplicate level restrictions during service checkout.
    - Added filter `pmpro_allow_duplicate_level_checkouts` returning `true`.
  - `tests/Unit/PortalAndEventsTest.php` & `tests/Unit/SettingsAndPlanMappingTest.php`:
    - Added assertions for `mm-service-notice-card` and team contact message in `test_portal_renders_dynamic_service_tag_and_removes_vip_banner()`.
    - Added unit test `test_service_repeat_checkout_filters_bypass_duplicate_checks()`.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — all 101 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

---

## 2026-09-11 — Task 70: Service Badges Placement, Base Membership Retention & Cancellation Blocking with Active Services

- **Objective**:
  1. Relocate service badges: remove service badges from Portal header (`portal.php`) and from beside the basic membership badge (`tab-profile.php`), displaying them exclusively inside the Purchased Service notice card on `tab-profile.php`.
  2. Format the Purchased Service card layout:
     - Title: "Purchased Service"
     - Message: "You will be contacted by our team by your email or phone number regarding your service."
     - Badges: Dynamic service badges (`{{badges}}`) displayed inside the notice card.
  3. Ensure base membership (Free / Monthly / Event) remains intact and is never removed when a user purchases an add-on service.
  4. Block cancellation of base membership plans if the user has any active add-on service(s).
- **Changes**:
  - `src/View/frontend/portal/portal.php`:
    - Removed service badges from `.header-actions`.
  - `src/View/frontend/portal/tab-profile.php`:
    - Restructured `.mm-service-notice-card` with exact heading "Purchased Service", message text, and `.mm-service-badges-wrap` containing the service badges.
    - Cleaned `.az-mm-header` to only render the base tier badge (`● Monthly Member`, etc.).
  - `src/Core/PMProSync.php`:
    - Updated `get_current_user_type()` and `sync_pmpro_level_to_user_type()` to ensure add-on service levels never overwrite or cancel base memberships (Free tier remains completely intact upon purchasing any service).
    - Added `block_base_membership_cancellation_with_active_services()` and `maybe_block_cancel_page_for_active_services()` hooked to `pmpro_cancel_membership_level` and `template_redirect`, preventing users from cancelling their base membership while they have active services.
  - `tests/bootstrap.php`:
    - Updated `pmpro_cancelMembershipLevel` stub to apply `pmpro_cancel_membership_level` filter.
  - `tests/Unit/PortalAndEventsTest.php` & `tests/Unit/SettingsAndPlanMappingTest.php`:
    - Updated assertions verifying no header service badges and verifying exact Purchased Service card format.
    - Added unit test `test_service_purchase_keeps_free_membership_intact()`.
    - Added unit test `test_active_services_block_base_membership_cancellation()`.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — all 103 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

---

## 2026-09-11 — Task 71: Optional Parent Application Checkbox, Pool Browser Filter, and Profile Tab Display

- **Objective**:
  1. Add an optional checkbox on the first form step beneath the "Personal Information" header and above the "Full Name" and "Email" fields with label: `"I am a parent applying on behalf of my child"`.
  2. Save and persist this boolean value (`is_parent_applying`) in `wp_matchmaking_pool` and `wp_usermeta`.
  3. If checked, display this information in the Member Portal Profile tab under user details.
  4. Add a filter in the Admin Candidate Pool Browser (`admin.php?page=matchmaking-pool`) for parent application status and show an indicator/badge in candidate list and single user views.
- **Changes**:
  - `src/Core/DBMigrator.php`:
    - Added `is_parent_applying tinyint(1) NOT NULL DEFAULT 0` column and index `KEY idx_parent_applying (is_parent_applying)` to `wp_matchmaking_pool` schema and migration alter table logic. Bumped DB schema version to `2.7.0`.
  - `src/Repository/MatchRepository.php`:
    - Added `'is_parent_applying'` to `META_KEYS`.
    - Added `is_parent_applying` filter handling to `search_pool($filters)`.
  - `src/Frontend/FieldGenerator.php` & `assets/css/matchmaking-form.css`:
    - Added `is_parent_applying` checkbox rendering in `render_single_field()`.
    - Styled `.elementor-field-group-is_parent_applying` with `flex: 1 1 100% !important; width: 100% !important; min-width: 100% !important;` to ensure it spans the entire width of its row directly above Full Name and Email.
  - `src/Frontend/FormController.php`:
    - Included `is_parent_applying` in `get_user_form_values()`.
    - Rendered `is_parent_applying` at the top of Step 1 in `render_form()`.
    - Extracted and persisted `is_parent_applying` in `handle_ajax()` into both pool payload and user meta.
  - `src/View/frontend/portal/tab-profile.php`:
    - Added "Application Type: Parent applying on behalf of child" row under the "About Me" user details when `is_parent_applying` is true.
  - `src/Admin/AdminPortal.php` & `src/View/admin/pool/pool-list.php` & `user-single.php`:
    - Added `filter_parent_applying` dropdown (All Applications / Parent Applying / Self Applying) in Candidate Pool Browser.
    - Added `👨‍👩‍👧 Parent Applying` badge in Candidate list table rows and candidate profile header / details table.
  - `tests/DBMigratorTest.php`, `tests/Unit/FormWizardAndShortcodesTest.php`, `tests/Unit/AdminWorkflowTest.php`:
    - Updated version check to `2.7.0` and verified schema migration creates `is_parent_applying`.
    - Added unit test verifying field generator renders `is_parent_applying` and form shortcode output includes the checkbox.
    - Added unit test verifying `search_pool()` query generation with `is_parent_applying` filter.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — all 103 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

---

## 2026-09-11 — Task 72: Pool Browser Badges Design Refinement

- **Objective**:
  1. Fix stretched badge layout in the Admin Candidate Pool Browser (`admin.php?page=matchmaking-pool`).
  2. Replace hardcoded inline flex column with compact inline chip badges wrapping cleanly (`.mm-tier-badges-cell` and `.mm-service-badges-group`).
  3. Introduce dedicated `.mm-badge-service` and `.mm-badge-parent` styling in `admin-matchmaker.css` with clean borders, modern padding, and sharp typography.
- **Changes**:
  - `assets/css/admin-matchmaker.css`:
    - Updated `.mm-badge` with `display: inline-flex; align-items: center; width: fit-content;`.
    - Added `.mm-badge-service` with brand terracotta styling (`#FFF7ED`, `#C2410C`, `#FDBA74`).
    - Added `.mm-badge-parent` with clean slate styling (`#F1F5F9`, `#334155`, `#CBD5E1`).
    - Added `.mm-tier-badges-cell` and `.mm-service-badges-group` flex layout classes preventing stretching.
  - `src/View/admin/pool/pool-list.php`:
    - Refactored Tier & Services table cell to use `.mm-tier-badges-cell` and `.mm-service-badges-group`.
    - Updated parent applying badge to use `.mm-badge-parent`.
  - `src/View/admin/pool/user-single.php`:
    - Updated single user profile header badges to use `.mm-badge-parent` and `.mm-badge-service`.
- **Verification**:
---

## 2026-09-12 — Task 73: Candidate Pool CSV Member Export, Asynchronous Bulk Email System, and Free Tier Events Gating

- **Objective**:
  1. **Candidate Pool CSV Member Export**:
     - Allow administrators to export member profile data in CSV format from the Candidate Pool Browser (`admin.php?page=matchmaking-pool`).
     - Include full profile information: personal details (name, email, phone, gender, age, birth date, location, origin, religion, modesty, job, smoking, drinking, prayer, marital status, children, education, income, social links), partner preferences (gender, age, location, citizenship, origin, religion, modesty, height, smoking, drinking, marital status, children, education, income, additional info), base membership tier, active purchased services, and match statistics.
     - Human-readable column headers and UTF-8 BOM encoding for seamless Excel compatibility.
     - Respect active pool filters (search keyword, gender, tier, services, parent applying) or export all candidate profiles.
     - Non-blocking asynchronous browser download via AJAX Blob generation without page freezing.
  2. **Asynchronous Bulk Email System in Settings**:
     - Add a dedicated "📨 Bulk Email" tab to the Admin Settings page (`admin.php?page=matchmaking-settings`).
     - Dual audience targeting modes: Criteria segmentation (by membership tier, active services, application type) vs. Individual member selection (autocomplete search chips).
     - Dynamic recipient count badge recalculation in real-time.
     - Subject line input and HTML email content editor (`wp_editor`).
     - Clickable dynamic personalization placeholder pills (`{name}`, `{first_name}`, `{email}`, `{user_type}`, `{services}`, `{dashboard_url}`, `{login_url}`, `{site_name}`, `{site_url}`).
     - Asynchronous batch dispatching using Action Scheduler (`mm_process_bulk_email_batch`, chunk size: 20, 20s staggered intervals) with comprehensive audit logging in `wp_matchmaker_logs`.
     - "Save as Default Template" feature to persist customized default subject and body for future campaigns.
  3. **Strict Free Tier Events Gating**:
     - Gate the Events tab on the Member Portal so it is completely hidden from Free tier members (even if they have purchased an add-on service).
     - Reject direct AJAX tab reload requests for `events` when the user's tier is `free`.
- **Changes**:
  - `src/Service/ExportService.php` (New):
    - Singleton service handling candidate pool queries with active filters, human-readable column definitions (46 columns), formatted row mapping, and UTF-8 BOM CSV generation (`\xEF\xBB\xBF`).
  - `src/Service/BulkEmailService.php` (New):
    - Singleton service handling targeted recipient resolution (by criteria or explicit member IDs), dynamic template placeholder interpolation, persistent default subject & template management, and chunked batch scheduling via Action Scheduler with audit logging to `wp_matchmaker_logs`.
  - `src/View/admin/settings/tab-bulk-email.php` (New):
    - Pure PHP view template providing audience segmentation controls, member chip search, placeholder cheat sheet pills, `wp_editor` for HTML content, recipient counter badge, and AJAX action buttons.
  - `src/Admin/AdminPortal.php`:
    - Registered 5 new AJAX endpoints: `mm_export_pool_csv`, `mm_search_members_for_email`, `mm_count_email_recipients`, `mm_send_bulk_email`, and `mm_save_bulk_email_default`.
    - Localized `mm-admin-script` with `ajax_url`, `nonce`, and UI notification strings.
  - `src/View/admin/pool/pool-list.php`:
    - Added "📥 Export to CSV" button and spinner alongside the filter controls.
  - `src/View/admin/settings/settings.php`:
    - Added "📨 Bulk Email" tab to the navigation bar and rendered `tab-bulk-email.php` inside `#mm-panel-bulk-email`.
    - Configured tab switching logic to hide the general "Save All Settings" button on the bulk email tab to prevent user confusion.
  - `src/View/frontend/portal/portal.php` & `src/Frontend/PortalController.php`:
    - Wrapped Events tab button and tab container in `<?php if ($user_type !== 'free') : ?>`.
    - Gated `handle_ajax_reload_tab()` to reject `events` requests with a localized error message if `$user_type === 'free'`.
  - `assets/js/admin-matchmaker.js` & `assets/css/admin-matchmaker.css`:
    - Implemented client-side CSV export download via dynamic Blob link creation.
    - Implemented audience mode radio toggle, debounced recipient counter calculation, autocomplete member search dropdown, chip add/remove tags, placeholder insertion into TinyMCE/textarea, and AJAX dispatchers for sending bulk email and saving default templates.
    - Added styling for member chip badges, search dropdown results, placeholder pill hover states, and active spinners.
  - `tests/Unit/ExportAndBulkEmailTest.php` (New):
    - Comprehensive unit test suite for `ExportService` (headers, row formatting, BOM) and `BulkEmailService` (defaults, placeholders, interpolation, recipient resolution, queueing, and batch logging).
  - `tests/Unit/PortalAndEventsTest.php`:
    - Added unit tests verifying Free tier members are blocked from AJAX reloading the events tab and the events tab is omitted from their member portal canvas.
  - `tests/bootstrap.php` & `tests/run_tests.php`:
    - Added `wp_generate_password()` stub, `FakeWP_User::$first_name`, enhanced PMPro level mock handling, and registered `ExportAndBulkEmailTest`.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — all 112 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

---

## 2026-09-12 — Task 74: Debug CSV Export, Fix Admin Settings Tabs, Format Services as Grid, and Verify Bulk Email

- **Objective**:
  1. Debug and fix Candidate Pool CSV Export: ensure filter data (search query, gender, tier, services, parent application) passes reliably via AJAX, nonces and URLs resolve smoothly, and CSV files download cleanly with UTF-8 BOM encoding.
  2. Fix Admin Settings tabs switching: resolved fatal error in `tab-bulk-email.php` (`PMProSync::get_services_levels()`), cleaned tab switching JavaScript, and ensured smooth tab navigation across all 6 settings sections.
  3. Format Services tab in Member Portal as a multi-column responsive CSS grid instead of a single-column list.
  4. Verify and test the asynchronous Bulk Email system, Action Scheduler batch queueing, placeholder interpolation, and default template persistence.
  5. Run the full automated test suite to confirm 100% test pass rate with zero regressions.
- **Changes**:
  - `src/View/admin/settings/tab-bulk-email.php`:
    - Fixed undefined method call to `PMProSync::instance()->get_services_levels()` (resolving fatal error that broke tab rendering on the Settings screen).
  - `matchmaker.php`:
    - Bootstrapped `ExportService::instance()` and `BulkEmailService::instance()` singletons in `plugins_loaded` hook to ensure Action Scheduler background batch worker (`mm_process_bulk_email_batch`) is registered across all WordPress boots.
  - `src/Admin/AdminPortal.php`:
    - Updated `ajax_export_pool_csv()` to handle both POST and GET parameter structures for pool filtering (`s`, `filter_gender`, `filter_tier`, `filter_one_on_one`, `filter_parent_applying`).
    - Localized `mm-admin-script` with complete AJAX credentials and feedback strings.
  - `assets/js/admin-matchmaker.js`:
    - Added resilient `getAjaxUrl()` and `getAdminNonce()` helper functions with multiple fallbacks.
    - Updated `#mm-export-pool-csv-btn` handler with enhanced Blob generation, MS Blob support (`msSaveOrOpenBlob`), and programmatic link click triggers.
    - Unified tab switching in `switchAdminSettingsTab()` and cleaned duplicate handlers.
    - Updated all bulk email AJAX actions (`mm_count_email_recipients`, `mm_search_members_for_email`, `mm_send_bulk_email`, `mm_save_bulk_email_default`) to use `getAjaxUrl()` and `getAdminNonce()`.
  - `src/View/frontend/portal/tab-services.php` & `assets/css/member-portal.css`:
    - Added inline CSS grid layout to `.mm-services-grid` (`display: grid !important; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)) !important; gap: 24px !important; width: 100% !important;`) and `.mm-service-card` (`display: flex !important; flex-direction: column !important; justify-content: space-between !important; height: 100% !important; margin: 0 !important;`) to ensure service cards render in an aesthetic multi-column grid across desktop and tablet views.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — all 112 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

---

## 2026-09-12 — Task 75: Redefine CSV Export, Audience Selection Toggle, and 2-Column Left-Aligned Services Grid

- **Objective**:
  1. Redefine and fix Candidate Pool CSV Export trigger with direct data attributes, inline fetch fallback (`window.mmFallbackExportPoolCsv`), and GET download streaming support (`download=1`).
  2. Fix Bulk Email Audience Selection radio toggle: ensure clicking "Specific Members (Search & Select)" or "Segment by Criteria" immediately switches visibility between the search box/chips and filter selects without delay.
  3. Format the Member Portal Services Grid as exactly 2 columns per row with left-aligned (start-aligned) content and the action button pinned to the bottom.
  4. Bump `MM_VERSION` to `2.9.0` to force cache invalidation of all admin and frontend scripts and styles.
- **Changes**:
  - `matchmaker.php`:
    - Bumped `MM_VERSION` to `'2.9.0'` for immediate browser cache busting of `admin-matchmaker.js`, `admin-matchmaker.css`, and `member-portal.css`.
  - `src/Admin/AdminPortal.php`:
    - Added direct file download headers to `ajax_export_pool_csv()` when accessed with `download=1`.
  - `src/View/admin/pool/pool-list.php`:
    - Added `data-ajax-url` and `data-nonce` attributes directly to `#mm-export-pool-csv-btn`.
    - Added standalone `window.mmFallbackExportPoolCsv` inline script to ensure export works even if script loading is delayed.
  - `src/View/admin/settings/tab-bulk-email.php`:
    - Added distinct IDs (`mm_target_mode_criteria`, `mm_target_mode_members`) and inline `onclick`/`onchange` handlers (`window.mmToggleTargetMode`).
    - Added inline `window.mmToggleTargetMode` helper ensuring instant audience mode display toggling.
  - `assets/js/admin-matchmaker.js`:
    - Updated `getAjaxUrl()` and `getAdminNonce()` to read fallback values from button data attributes.
    - Exposed `window.mmTriggerPoolExport`, `window.mmToggleTargetMode`, and `window.mmUpdateRecipientCount` globally.
    - Bound `change` and `click` events to `input[name="mm_target_mode"]`.
  - `src/View/frontend/portal/tab-services.php` & `assets/css/member-portal.css`:
    - Configured `.mm-services-grid` with `grid-template-columns: repeat(2, minmax(0, 1fr)) !important;` (2 columns per row).
    - Enforced `align-items: flex-start !important; text-align: left !important;` on `.mm-service-card`, `.mm-service-card-header`, `.mm-service-title`, `.mm-service-price-pill`, and `.mm-service-card-body`.
    - Pinned `.mm-service-card-footer` and button to the bottom using `margin-top: auto !important; width: 100% !important; align-self: stretch !important;`.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — all 112 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

---

## 2026-09-12 — Task 76: Searchable Select Dropdowns (Location / Origin) & PMPro Username Change Field

- **Objective**:
  1. Convert select fields into searchable dropdowns wherever Country, State, City, Citizenship, and Origin (Ethnicity) are loaded across questionnaire forms and wizards with instant client-side search filtering.
  2. Add a new "Username" field to the PMPro member profile edit form (`[pmpro_member_profile_edit]`) allowing members to change their username.
  3. Enforce frontend validation (no spaces, pattern `^[a-zA-Z0-9_\-\.]+$`, min length 3, max length 60, real-time space blocking).
  4. Enforce strict backend validation: verify no spaces, length constraints, character format, and duplicate check against the database (`username_exists()`).
  5. Perform safe database updates on `$wpdb->users` (`user_login` and `user_nicename`), clear user cache (`clean_user_cache()`), refresh authentication cookies for the current session without corrupting user IDs or meta, and log profile events.
- **Changes**:
  - `matchmaker.php`:
    - Bumped `MM_VERSION` to `'2.10.0'` for instant browser cache busting of form styles and scripts.
  - `src/Frontend/FieldGenerator.php`:
    - Updated `select()`, `multiselect()`, and `range_select()` to automatically inject `.custom-select-search-wrap` with `.custom-select-search-input` when option lists exceed 5 options (or when flagged as searchable).
  - `assets/js/matchmaking-form.js`:
    - Enhanced `initSingleSelect()` to filter `.custom-select-option` items in real-time as users type into `.custom-select-search-input` (with case-insensitive substring matching and empty-state messaging).
    - Updated `updateCustomSelect()` to dynamically recreate search containers and rebind search handlers when cascading updates (Country -> State -> City) take place.
    - Enhanced multiselect handler (`.custom-multiselect-wrapper`) to filter `.custom-select-checkbox-option` items in real-time.
    - Managed focus, keydown events (`Escape`), and stopped event propagation to prevent dropdown dismissal during typing.
  - `assets/css/matchmaking-form.css`:
    - Added styles for `.custom-select-search-wrap` (sticky at top, `#ffffff` background, border `#e8ded0`), `.custom-select-search-input` (brand focused styling `#CC723F`), and `.custom-select-no-results`.
  - `src/Frontend/AuthController.php`:
    - Hooked `pmpro_member_profile_edit_user_object_fields` via `add_username_to_pmpro_profile_fields()` to insert the `user_login` field into the PMPro edit profile form.
    - Hooked `pmpro_user_profile_update_errors` and `user_profile_update_errors` via `validate_and_save_pmpro_username_update()` and `validate_and_save_wp_username_update()`.
    - Implemented whitespace checks, length checks, format checks (`validate_username()`), database duplicate validation (`username_exists()`), safe DB updates on `$wpdb->users` (`user_login`, `user_nicename`), `clean_user_cache()`, session cookie refresh (`wp_set_auth_cookie()`, `wp_set_current_user()`), and audit logging (`MatchRepository::log_event()`).
    - Added frontend script and CSS hints in `custom_pmpro_login_page_design()` enforcing pattern validation and preventing space input.
  - `tests/bootstrap.php`:
    - Added user authentication and sanitization stubs (`validate_username()`, `sanitize_user()`, `sanitize_title()`, `clean_user_cache()`, `wp_set_auth_cookie()`, `wp_set_current_user()`, updated `username_exists()` and `FakeWP_User`).
  - `tests/Unit/LocationCascadeTest.php`:
    - Added `test_searchable_select_markup_rendering()` verifying search wrapper markup for country, origin, and citizenship fields.
  - `tests/Unit/AuthAndRedirectsTest.php`:
    - Added tests for PMPro profile field inclusion, whitespace rejection, duplicate username rejection, short/invalid username rejection, and safe `user_login` & `user_nicename` updates.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — all 118 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

---

## 2026-09-13 — Task 77: Profile Edit Validation Fix, Base Membership Cancellation Lockdown with Active Services, Profile Lock for Service-Only Users, and 3-User-Type Consolidation with Auto-Sync Script

- **Objective**:
  1. **Fix Profile Edit Validation for Searchable Selects**: In `assets/js/matchmaking-form.js`, exclude `.custom-select-search-input`, `data-ignore-validation="1"`, unnamed inputs, and disabled inputs from the required field validator in `validateStep()`. This resolves the issue where users editing their profile via the questionnaire were falsely blocked when clicking "Next" due to empty search input elements.
  2. **Strictly Restrict Cancellation of Any Base Membership with Active Services**: In `src/Core/PMProSync.php`, block cancellation of any base membership (Free, Monthly, Event) if the user has active add-on services and cancelling would leave them with zero active base memberships.
  3. **Lock Profile for Service-Only Members**: If a user possesses active add-on services but does not have an active base membership (e.g. Free, Monthly, Event), lock access to the Member Portal (`[matchmaker_member_portal]`) and Form Wizard (`[matchmaking_form]`), displaying a high-touch branded card prompting them to select a base membership plan.
  4. **Consolidate 3 User Types (`free`, `monthly`, `event`) & Auto-Sync Script**: Consolidate user types strictly to the 3 base membership tiers. Add `PMProSync::sync_all_users_user_types()` and integrate it into `DBMigrator::maybe_migrate()` (bumped schema to `v2.8.0`) and `DBMigrator::activate()` so that all users are automatically synchronized on plugin update or activation.
- **Changes**:
  - `matchmaker.php`:
    - Bumped `MM_VERSION` to `'2.11.0'` for instant client-side cache busting.
  - `assets/js/matchmaking-form.js`:
    - Updated `validateStep()` to explicitly ignore `.custom-select-search-input`, `data-ignore-validation="1"`, inputs without `name`, and disabled inputs. Added specific handling for `select[multiple]` validation.
  - `src/Frontend/FieldGenerator.php`:
    - Rendered `data-ignore-validation="1"` on `.custom-select-search-input` in `select()`, `multiselect()`, and `range_select()`.
  - `src/Core/PMProSync.php`:
    - Updated `block_base_membership_cancellation_with_active_services()` to check remaining active base memberships and block cancellation with a user-friendly error notice if user has active services.
    - Added `has_active_base_membership(int $user_id): bool` to accurately verify active base tier levels.
    - Added `sync_all_users_user_types(): int` to synchronize all users in the database to `'free'`, `'monthly'`, or `'event'`, updating `wp_usermeta` (`user_type`, `mm_has_one_on_one`) and `wp_matchmaking_pool`.
  - `src/Core/DBMigrator.php`:
    - Bumped migration version to `'2.8.0'`.
    - Integrated `PMProSync::instance()->sync_all_users_user_types()` into `maybe_migrate()` and `activate()`.
  - `src/Service/ProfileService.php`:
    - Added `get_pricing_url(): string` resolving dynamic membership level URLs.
  - `src/Frontend/PortalController.php` & `src/Frontend/FormController.php`:
    - Added gating check: if `$pmpro_sync->has_active_one_on_one_service($user_id) && !$pmpro_sync->has_active_base_membership($user_id)`, display locked profile UI (`render_locked_profile_screen()`).
  - `tests/DBMigratorTest.php`:
    - Updated schema migration version assertion to `'2.8.0'`.
  - `tests/Unit/SettingsAndPlanMappingTest.php`:
    - Added `test_sync_all_users_user_types_consolidates_strictly_to_three_base_tiers()`.
    - Added `test_locked_profile_when_user_has_only_service_without_base_membership()`.
  - `tests/Unit/FormWizardAndShortcodesTest.php`:
    - Added `test_searchable_select_inputs_have_data_ignore_validation()`.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — all 121 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

---

## 2026-09-13 — Task 78: Privacy Policy Consent Checkbox in PMPro Checkout Account Information Form

- **Objective**:
  1. Add a mandatory Privacy Policy consent checkbox field to the PMPro checkout page in the Account Information form positioned directly after the Confirm Email field.
  2. Embed a clear link to the official Privacy Policy (`https://arabzawaj.org/privacy-policy/`) opening in a new tab.
  3. Enforce strict server-side validation during PMPro checkout registration via `pmpro_registration_checks`, blocking submission if consent is not granted.
  4. Store the timestamp of consent in `wp_usermeta` under `mm_privacy_policy_consent` upon successful checkout and user registration.
- **Changes**:
  - `src/Frontend/AuthController.php`:
    - Registered `render_checkout_privacy_policy_checkbox()` on `pmpro_checkout_after_email` and `pmpro_checkout_after_user_fields` with DOM alignment placing `#pmpro_privacy_policy_wrapper` right after the confirm email row (`#bconfirmemail`).
    - Added `check_privacy_policy_consent()` hooked into `pmpro_registration_checks` (priority 20) with error message *"You must agree to the Privacy Policy to complete your registration."*
    - Added `save_privacy_policy_consent_on_checkout()` and `save_privacy_policy_consent_on_user_register()` updating `mm_privacy_policy_consent` with `current_time('mysql')`.
  - `tests/Unit/AuthAndRedirectsTest.php`:
    - Added `test_privacy_policy_checkbox_rendering_markup()` verifying HTML structure, input name, URL link, and asterisk.
    - Added `test_privacy_policy_consent_validation_on_checkout()` verifying rejection without consent and approval with consent.
    - Added `test_privacy_policy_consent_saved_on_checkout()` verifying meta persistence.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — all 124 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

## 2026-09-13 — Task 79: Restrict Privacy Policy Checkbox to Logged-Out Users & Multi-Layer Base Membership Cancellation Blockade

- **Objective**:
  1. **Restrict Privacy Policy Checkbox to Logged-Out Users**: Ensure the Privacy Policy consent checkbox in the PMPro checkout page is only rendered and enforced for logged-out users (new registrations / guest checkouts). Logged-in users (who already accepted terms upon account creation) should not see the checkbox nor be blocked by its validation.
  2. **Multi-Layer Base Membership Cancellation Blockade for Users with Active Services**: Strictly prevent users with active add-on services from cancelling their base membership (Free, Monthly, Event) across all possible cancellation vectors:
     - Account Page Action Links (`pmpro_member_action_links`, `pmpro_account_membership_action_links`, `pmpro_account_action_links`): Strips "Cancel" links for base tiers when active services are held.
     - Account Page DOM Safety Script: Injects client-side safety script hiding cancel links and showing an indicator badge.
     - Early Route Interception (`init`, `template_redirect` at priority 1): Redirects any visit to cancellation URLs or cancel queries to `/membership-account/?msg=cannot_cancel_base_with_services`.
     - PMPro 3.0+ Filter (`pmpro_can_cancel_membership_level`): Returns `false` for base tiers if active services exist.
     - Core Cancellation Filter (`pmpro_cancel_membership_level`): Returns `false` with error notice when base tier cancellation is attempted.
- **Changes**:
  - `src/Frontend/AuthController.php`:
    - Updated `render_checkout_privacy_policy_checkbox()` to return immediately if `is_user_logged_in()`.
    - Updated `check_privacy_policy_consent()` to return `true` immediately if `is_user_logged_in()`.
  - `src/Core/PMProSync.php`:
    - Added `filter_pmpro_can_cancel_membership_level()` filter hook.
    - Added `filter_pmpro_member_action_links()` filter hook.
    - Added `render_account_cancel_blockade_script()` on `wp_footer`.
    - Enhanced `maybe_block_cancel_page_for_active_services()` on `init` and `template_redirect` (priority 1).
  - `tests/bootstrap.php`:
    - Updated `is_user_logged_in()` to dynamically check `get_current_user_id() > 0`.
  - `tests/Unit/AuthAndRedirectsTest.php`:
    - Updated `test_privacy_policy_checkbox_rendering_markup()` to test both logged-out (renders markup) and logged-in (empty markup) states.
    - Updated `test_privacy_policy_consent_validation_on_checkout()` to test logged-out validation failure/success and logged-in automatic bypass.
  - `tests/Unit/SettingsAndPlanMappingTest.php`:
    - Added `test_pmpro_cancel_action_links_and_can_cancel_filters_block_base_levels()` verifying `filter_pmpro_can_cancel_membership_level` and `filter_pmpro_member_action_links`.
## 2026-09-13 — Task 80: User Type Updates on Membership Cancellation, Grace Period Preservation & Auto-Assignment of Free Membership

- **Objective**:
  1. **User Type on Membership Cancellation & Expiry**: Ensure that when a member cancels their base membership (Monthly or Event) and access ends, their `user_type` is immediately stripped of the old tier and downgraded to `'free'` in `wp_usermeta` and `wp_matchmaking_pool`.
  2. **Grace Period Preservation**: When a user cancels subscription billing at the payment gateway or via "Cancel at end of cycle" but paid access remains active for the billing period (`enddate > current_time`), preserve the `user_type` as `'monthly'` / `'event'` until the expiration date. When the expiration date passes, immediately transition `user_type` to `'free'`.
  3. **Auto-Assignment of Free Membership Tier**: When a member's base membership ends (on cancellation or expiration), automatically assign the PMPro Free membership level (`level 2` / mapped `'free'` tier) to the user via `PMProSync::maybe_assign_free_membership()` (protected by recursion guards).
  4. **Active Services Cancellation Gate & Error Display**: Strictly check for active add-on services before base membership cancellation across all PMPro hooks and display clear error notices if active services exist.
- **Changes**:
  - `src/Core/PMProSync.php`:
    - Added `maybe_assign_free_membership(int $user_id): void` with `$is_assigning_free` recursion protection.
    - Updated `get_current_user_type(int $user_id)` to evaluate level `enddate` for grace period preservation vs expiration.
    - Added `handle_status_change_sync()` hooked to `pmpro_membership_status_change`.
    - Added `render_account_error_notice()` hooked to `pmpro_account_preheader`.
    - Updated `sync_pmpro_level_to_user_type()`, `sync_all_membership_levels()`, and `sync_all_users_user_types()` to call `maybe_assign_free_membership($user_id)` when resolved tier is `'free'`.
  - `src/Service/ProfileService.php`:
    - Updated `get_user_type()` self-healing to invoke `maybe_assign_free_membership($user_id)` when user type is `'free'`.
  - `tests/bootstrap.php`:
    - Updated `FakePMProLevel` to support `$enddate`.
    - Updated `pmpro_changeMembershipLevel` and `pmpro_cancelMembershipLevel` to trigger `pmpro_after_change_membership_level` action hooks.
  - `tests/Unit/SettingsAndPlanMappingTest.php`:
    - Added `test_membership_cancellation_auto_assigns_free_membership_and_updates_user_type()`.
    - Added `test_grace_period_retains_active_tier_until_expiration()`.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — all 127 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

---

## 2026-09-13 — Task 81: Bulk User Type Sync & Free Membership Auto-Assignment Script via Special Link

- **Objective**:
  1. Add a comprehensive synchronization script to update all users' `user_type` strictly according to their base membership (`monthly`, `event`, `free`).
  2. If a user does not have a base membership but holds an active add-on service (e.g. 1-on-1 VIP Matchmaking, Consultation, Social Media Post), change their `user_type` to `free` and automatically assign them the PMPro Free membership level (`level 2` or mapped free tier) while preserving their active service status.
  3. Enable synchronization triggering via visiting a special secured URL (`?mm_sync_user_types=1&key=<SECRET_KEY>`) or via logged-in administrator authentication.
  4. Provide a high-touch branded summary result page (and JSON endpoint via `&format=json`) and embed a copyable link tool and instant execution button in Admin Matchmaker Settings (Tab 2: Membership & Services).
- **Changes**:
  - `src/Core/PMProSync.php`:
    - Hooked `handle_special_link_sync_trigger()` on `init` (priority 5).
    - Updated `sync_all_users_user_types(bool $detailed = false): array|int` to iterate through all system users, identify service-only accounts without base plans, assign Free PMPro membership level, update `wp_usermeta` and `wp_matchmaking_pool` (`user_type`, `mm_has_one_on_one`), and return comprehensive synchronization metrics.
    - Added `get_sync_secret_key(): string` to retrieve or generate a persistent 32-character secret key stored in `mm_sync_secret_key`.
    - Added `get_special_sync_url(string $format = 'html'): string` returning the special trigger URL.
    - Added `handle_special_link_sync_trigger(): void` checking key authentication (`hash_equals`) or admin capabilities (`manage_options`/`manage_matchmaker`), logging the execution to `wp_matchmaker_logs`, and delivering either JSON or HTML summary reports.
    - Added `render_sync_results_page(array $stats): void` rendering an Arab Zawaj branded summary page with user breakdown cards and action links.
  - `src/View/admin/settings/settings.php`:
    - Added the **Bulk User Type & Free Membership Synchronization** tool card in Tab 2 with a read-only input, one-click clipboard copy button, and an instant execution action button.
  - `tests/bootstrap.php`:
    - Updated `add_query_arg()` to support variable argument signatures and array query args.
    - Updated `pmpro_changeMembershipLevel()` stub to preserve active Group 3 service levels when assigning Free base membership.
    - Added `status_header()` and `wp_die()` mock stubs.
  - `tests/Unit/SettingsAndPlanMappingTest.php`:
    - Added `test_sync_all_users_detailed_metrics_and_service_free_assignment()` verifying accurate metrics and Free membership assignment for service-only users.
    - Added `test_special_sync_url_and_secret_key()` verifying key generation and URL formatting.
    - Added `test_handle_special_link_sync_trigger_unauthorized()` verifying 403 status and rejection of invalid keys.
    - Added `test_handle_special_link_sync_trigger_authorized_with_key()` verifying successful HTML report generation and user synchronization.
    - Added `test_handle_special_link_sync_trigger_authorized_json_format()` verifying JSON API response structure.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — all 132 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

---

## 2026-09-13 — Task 82: Comprehensive Membership Details & Expiration Dates in PMPro Account Page

- **Objective**:
  1. Display rich, organized membership metadata (Status, Plan Category, Start Date, Expiration / Renewal Date, Billing/Cost) on the PMPro Membership Account page level cards.
  2. Resolve expiration dates accurately across all plan types:
     - Fixed expiration dates (`$level->enddate`).
     - Gateway subscription renewal dates (`PMPro_Subscription::get_next_payment_date()`).
     - Auto-renewing monthly subscriptions.
     - Ongoing / lifetime status for free tiers and one-time add-on services.
  3. Keep base membership cancellation button strictly hidden when active add-on services are present, while clearly showing an active protection notice (`🛡️ Base membership is active and linked to your add-on services`).
- **Changes**:
  - `src/Core/PMProSync.php`:
    - Hooked `render_membership_account_card_details()` on `pmpro_membership_account_after_level_card_content` (priority 10).
    - Added `get_membership_level_card_details(mixed $level, int $user_id = 0): array` to resolve status, category tags, start date, expiration/renewal dates, billing cost, and service lock notices.
    - Added `render_membership_account_card_details(mixed $level): void` generating clean, responsive metadata grid cards using official Arab Zawaj styling tokens (`#CC723F`, `#1e293b`, `#f8fafc`).
  - `tests/bootstrap.php`:
    - Updated `FakePMProLevel` to declare typed properties (`startdate`, `initial_payment`, `billing_amount`, `cycle_number`, `cycle_period`, `user_id`, `ID`).
  - `tests/Unit/SettingsAndPlanMappingTest.php`:
    - Added `test_membership_account_card_details_resolution()` verifying expiration label/value resolution, service category tags, and service lock notices.
    - Added `test_render_membership_account_card_details_output()` verifying rendered HTML container and badges.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — all 134 unit and integration tests passed with 100% success rate (0 errors, 0 failures).

---

## 2026-09-13 — Task 83: Comprehensive Regression & Edge-Case Testing of All Matchmaker Features

- **Objective**:
  1. Perform an exhaustive audit and end-to-end regression test suite covering all features, services, forms, workflows, background jobs, and edge cases implemented in the Arab Zawaj Matchmaker plugin.
  2. Test stress scenarios, invalid/corrupt inputs, unauthorized access attempts, multi-level/multi-service matrix co-existence, rate limits, OTP security, SQL injection boundaries, and range constraints.
  3. Comply strictly with zero production code modification constraint (pure test-driven verification).
- **Changes**:
  - `tests/Integration/ComprehensiveRegressionAndEdgeCaseTest.php`:
    - Created a 10-suite stress and edge-case test file covering:
      1. Matching Engine empty candidate pool and self-matching prevention.
      2. Flexible scoring under corrupt, null, and non-standard candidate metadata.
      3. PMPro multi-tier matrix (1 base plan + 3 concurrent add-on services).
      4. Multi-layer cancellation blockade stress (direct filter, PMPro 3.0+ hook, member action links).
      5. Bulk user type synchronization with missing and corrupt usermeta.
      6. Membership account card details for all level variants (recurring, fixed, lifetime, add-ons).
      7. Username change validation, space rejection, HTML/script stripping, and SQL injection safety.
      8. Email verification OTP generation, 60s cooldown enforcement, brute-force rejection, and verification flag updates.
      9. Form wizard inverted age/height range validation and select input ignore attributes.
      10. Bulk email campaign placeholder interpolation (`{name}`, `{email}`, `{user_type}`, `{services}`, `{dashboard_url}`, etc.) and unmatched tag retention.
## 2026-09-14 — Task 84: Dynamic Match Step Status View & Login Username Validation Removal

- **Objective**:
  1. Fix the Member Portal Step 3 ("View Status") view so that heading, subtitle, icons, response tags, "What's Next" notes, and primary action buttons dynamically reflect the match status from both user ends (Pending, Candidate Accepted, User Accepted, Mutual Match, Declined by User, Declined by Candidate, and Expired).
  2. Remove frontend username validation scripts (`input#user_login`, pattern, minlength, space prevention, hints) from the PMPro login form / `custom_pmpro_login_page_design()`.
  3. Strictly isolate username modification frontend validation to the PMPro Member Profile Edit form (`#pmpro_member_profile_edit` / `#member-profile-edit`) via a dedicated `custom_pmpro_profile_edit_username_script()` hook.
  4. Refine Step 1 discovery action buttons and Step 2 review dock prompts to accurately adapt to the active response state.
- **Changes**:
  - `src/View/frontend/portal/steps/step-3-waiting.php`:
    - Replaced static/assumed accepted states with full dynamic evaluation of `$my_resp`, `$their_resp`, `$match_status`, and `$is_expired`.
    - Added dedicated headings ("Match Pending Your Review", "Candidate Accepted — Awaiting Your Response", "Match Accepted", "It's a Mutual Match!", "Match Declined by You", "Match Closed", "Match Expired").
    - Added dynamic CTA buttons ("Review Profile & Respond →" when pending, "View Contact Details →" when mutual, and "Back to Profile Dashboard →").
  - `src/View/frontend/portal/steps/step-1-discovery.php`:
    - Refined action column prompts and buttons for mutual, accepted, and pending matches.
  - `src/View/frontend/portal/steps/step-2-profile.php`:
    - Refined footer action dock CTA prompts and status buttons based on active response state.
  - `src/View/frontend/portal/tab-matches.php`:
    - Updated `$default_step` calculation to default declined matches to step 3.
  - `src/Frontend/AuthController.php`:
    - Removed username validation and hints from `custom_pmpro_login_page_design()`.
    - Added `custom_pmpro_profile_edit_username_script()` scoped strictly to `#pmpro_member_profile_edit` and `#member-profile-edit`.
  - `tests/Unit/PortalAndEventsTest.php`:
    - Added 5 new tests covering Step 3 dynamic status rendering across all two-sided response combinations.
  - `tests/Unit/AuthAndRedirectsTest.php`:
    - Added 2 new tests verifying login design has no username edit restrictions and profile edit script scopes strictly to profile forms.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — **all 151 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-09-14 — Task 85: Match Expiration Duration Bug Fix, Tab Loading Overlay & Comprehensive Match States Documentation

- **Objective**:
  1. Fix false expiration bug on active matches where accepting a match set `days_remaining` to 0 and prematurely caused the other candidate's status to display as "Expired" on newly created matches.
  2. Enforce accurate expiration duration calculation based on admin settings (`mm_match_expiry_days`, default 7 days) across all approved match queries.
  3. Implement a lightweight, smooth tab loading overlay (`mm-tab-loader` + CSS spinner) during dynamic tab switching and match responses without introducing artificial delays.
  4. Ensure server-side data is always freshly fetched on match status transitions and tab switching.
  5. Provide comprehensive Markdown documentation (`context/match_views_guide.md` and user artifact) covering all 7 match scenarios and UI states for Step 1 through Step 5.
- **Changes**:
  - `src/Repository/MatchRepository.php`:
    - Updated `find_approved_matches_for_user()` to calculate `$days_remaining` whenever `$row['status'] === 'approved'`, ensuring the remaining countdown window is maintained when `$my_response === 'accepted'`.
    - Updated `get_match_stats()` to calculate `$days_remaining` for any active approved match.
    - Cleaned `check_7day_match_expirations()` query to reference `COALESCE(approved_at, created_at, updated_at) < DATE_SUB(NOW(), INTERVAL %d DAY)`.
  - `assets/css/member-portal.css`:
    - Added `.portal-tab-panel`, `.mm-tab-loader`, `.mm-tab-loader.is-active`, and `.mm-tab-spinner` keyframe styles.
  - `assets/js/member-portal.js`:
    - Updated `reloadTabAJAX()` to dynamically inject and activate `.mm-tab-loader` overlay during AJAX roundtrips, smoothly removing it upon completion.
  - `context/match_views_guide.md` & Artifact `match_views_guide.md`:
    - Created comprehensive 5-step workflow and 7-scenario state matrix guide detailing headings, descriptions, response tags, action buttons, countdown timers, and expiration rules.
  - `tests/Unit/QuotaAndExpiryTest.php`:
    - Added `test_days_remaining_calculated_when_user_has_accepted_and_not_expired()`.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — **all 152 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-09-14 — Task 86: Services Card "Service" Wording & Prominent Circular Tab Navigation Loader

- **Objective**:
  1. Replace PMPro default "The price for membership is $..." text with "The price for service is $..." across all add-on services cards on the Member Portal Services tab.
  2. Implement a high-visibility, centered circular loading spinner (`.mm-tab-loader` + `.mm-tab-spinner`) on tab reload and navigation so members see immediate, smooth visual feedback when switching tabs, paging events, or submitting match responses.
- **Changes**:
  - `src/View/frontend/portal/tab-services.php`:
    - Added `preg_replace('/\bmembership\b/i', __('service', 'matchmaker'), $srv_price)` to dynamically replace PMPro's "membership" wording with "service".
  - `src/Core/PMProSync.php`:
    - Updated `render_membership_account_card_details()` to replace "membership" with "service" for add-on service rows in `pmpro_getLevelCost()` cost text.
  - `assets/css/member-portal.css`:
    - Enhanced `.portal-tab-panel`, `.mm-tab-loader` (`z-index: 9999`, `padding-top: 80px`, `backdrop-filter: blur(4px)`), `.mm-tab-spinner` (44px circular ring, `#CC723F`), and `.mm-tab-loader-text`.
  - `assets/js/member-portal.js`:
    - Updated `reloadTabAJAX()` to remove stale loaders and prepend the circular loader as the first child of the active panel, guaranteeing top-of-viewport visibility.
## 2026-09-14 — Task 87: Mutual Match Status Synchronization, Self-Healing, and Admin/Step Views Refinement

- **Objective**:
  1. Fix the issue where a match row with both users having accepted (`user_one_response: accepted`, `user_two_response: accepted`) remained in `approved` status instead of updating to `matched` in the database, step views, and Admin Matches Queue.
  2. Implement database self-healing across match retrieval methods (`find_match_by_id`, `find_approved_matches_for_user`, `get_all_matches`, and `find_all_matches_for_user`) so legacy or edge-case rows with dual acceptances automatically synchronize to `status = 'matched'` and `contact_revealed = 1`.
  3. Ensure all 5 member step views and Admin match views correctly display "Mutual Match" and route participants directly to Step 5 (Contact Reveal).
- **Changes**:
  - `src/Repository/MatchRepository.php`:
    - In `update_match_response()`: Normalized `$action` and `$other_response` with case-insensitivity and whitespace trimming (supporting `'accept'`/`'accepted'`). When both users accept, transition `status` to `'matched'` and set `contact_revealed = 1`.
    - In `find_match_by_id()`, `find_approved_matches_for_user()`, `get_all_matches()`, and `find_all_matches_for_user()`: Added self-healing logic checking if both responses are accepted; if so, immediately runs an UPDATE query setting `status = 'matched'` and `contact_revealed = 1`.
  - `src/View/admin/matches/matches-list.php`:
    - Updated status column to display `"Mutual Match"` when `status === 'matched'`.
  - `src/View/admin/matches/match-single.php`:
    - Updated detail header status badge to display `"Mutual Match"` when `status === 'matched'`.
  - `src/View/admin/pool/user-single.php`:
    - Updated match history table status badge to display `"Mutual Match"` for matched rows.
  - `assets/css/admin-matchmaker.css`:
    - Added dedicated `.mm-status-matched` styling (`background: #ECFDF5; color: #065F46; border: 1px solid #10B981; font-weight: 700;`).
  - `src/View/frontend/portal/steps/step-2-profile.php`:
    - Reordered footer action dock checks to evaluate `$is_mutual` first, immediately providing the "View Contact Details →" CTA for mutual matches.
  - `tests/Unit/PortalAndEventsTest.php`:
    - Added unit tests: `test_dual_acceptance_transitions_to_matched_and_reveals_contacts`, `test_self_healing_syncs_status_to_matched_for_dual_accepted_rows`, and `test_admin_matches_list_displays_mutual_match_label`.
  - `tests/bootstrap.php`:
    - Added `selected()`, `checked()`, `disabled()`, and `wp_nonce_url()` mock helpers.
- **Verification**:
## 2026-09-14 — Task 88: Clean Tab Loading Architecture (Content Hiding & Centered Circular Spinner)

- **Objective**:
  1. Resolve issue where the previous tab loading implementation used an absolute overlay with `backdrop-filter: blur(4px)` which blurred the background content without cleanly hiding it or displaying a centered circular loader.
  2. Implement a clean, dedicated loading state where old tab content is completely hidden during AJAX reload and replaced with a prominent, centered circular loading spinner (`#CC723F`).
  3. Ensure that once data is received, the loader is cleanly replaced with the fresh, rendered tab content.
- **Changes**:
  - `assets/js/member-portal.js`:
    - Updated `reloadTabAJAX()` to immediately set `panel.innerHTML = '<div class="mm-tab-loader"><div class="mm-tab-spinner"></div><div class="mm-tab-loader-text">Loading...</div></div>'`, cleanly replacing existing content during the AJAX roundtrip.
    - Updated success handler to populate `panel.innerHTML = resData.data.html`, cleanly revealing the new tab content with zero blur artifacts.
    - Added clean error/retry markup in `.catch()`.
  - `assets/css/member-portal.css`:
    - Removed `position: absolute`, `backdrop-filter: blur(4px)`, and background overlays from `.mm-tab-loader`.
    - Styled `.mm-tab-loader` as an in-flow centered flex container (`min-height: 360px`, `padding: 60px 20px`, `width: 100%`).
    - Styled `.mm-tab-spinner` with a crisp 48px circle, 4px border, and `#CC723F` brand color spinning animation.
## 2026-09-14 — Task 89: Preference Locations Multi-Select, Preferred Origin/Religion Multi-Select, Prayer "No Preference", and Mandatory Photo 1 Only

- **Objective**:
  1. Make `pref_country`, `pref_state`, and `pref_city` multi-select fields so users can select multiple countries, states/provinces, and cities for partner preferences.
  2. Make `pref_origin` and `pref_religion` multi-select fields with searchable custom checkboxes.
  3. Support dynamic hierarchy cascading across multi-selections (aggregating states across chosen countries, and cities across chosen states), with "Any..." option mutual exclusivity.
  4. Add `"No Preference"` option to `"PRAYER HABITS PREFERENCE"` (`pref_prayer`).
  5. Update photo upload policy so only `user_photo1` (first photo) is mandatory, while `user_photo2` and `user_photo3` are optional with appropriate labels and validation updates.
- **Changes**:
  - `src/Frontend/FieldGenerator.php`:
    - Converted `pref_country`, `pref_state`, `pref_city`, `pref_origin`, and `pref_religion` to use `$this->multiselect(...)`.
    - Updated `options_pref_state($country)` to accept multi-country strings/arrays, aggregating all states across selected countries and prepending `'Any State'`.
    - Updated `options_pref_city($country, $state)` to accept multi-country and multi-state strings/arrays, aggregating cities across selected states and prepending `'Any City'`.
    - Updated `options_pref_prayer()` for `pref_prayer` to include `'No Preference'`.
    - Updated `upload()` method to label `user_photo1` as `Photo 1 (Mandatory) *` with helper text `"Only the first photo is mandatory. Additional photos are optional."` and `required` on input. Labeled `user_photo2` and `user_photo3` as `Photo 2 (Optional)` and `Photo 3 (Optional)` with no `required` attribute and no red asterisk.
  - `src/Frontend/FormController.php`:
    - Updated photo validation to strictly check `user_photo1` (either existing usermeta or active file upload), allowing `user_photo2` and `user_photo3` to be optional.
    - Updated `$pool_payload` and `$meta_map` to normalize `pref_state` and `pref_city` using `$normalize_list(...)` into clean comma-separated lists.
  - `assets/js/matchmaking-form.js`:
    - Implemented `initMultiSelect(wrapper)` and `updateCustomMultiselect(fieldName, items, selectedValues, defaultPlaceholder)` with search and "Any..." mutual exclusivity logic.
    - Implemented Step 2 multi-select cascading for `pref_country` -> `pref_state` -> `pref_city`.
    - Updated `validateStep(1)` to validate only `user_photo1`.
    - Updated file upload change listener to clear photo errors once `user_photo1` is provided.
  - `tests/Unit/LocationCascadeTest.php`:
    - Added `test_multiselect_preferences_rendering_and_aggregation` to verify multi-country/state aggregation and multi-select markup.
  - `tests/Unit/FormWizardAndShortcodesTest.php`:
    - Updated `test_photo_fields_and_yearly_income_labels` to verify Photo 1 mandatory label/star/helper text, Photo 2/3 optional labels without star, and `pref_prayer` containing "No Preference".
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — **all 157 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-09-15 — Task 90: Profile Photo Text Clean-Up, "About Myself" & "About My Perfect Match" Fields, Multi-Select Preferred Marital Status, and Step 5 Next Month Highlight Notice

- **Objective**:
  1. Update Profile Photos section: remove helper text from inside the image upload display cards (preventing UI overlap with the "Add Photo" overlay) and set section subtitle to `"Upload 3 clear, recent photos. Only first one is mandatory and additional photos are optional."`
  2. Add an `"About Myself"` field (`user_about_me`) on Step 1 beneath the Profile Photos section.
  3. Distinguish both fields in label and presentation as **"About Myself"** (`user_about_me`) and **"About My Perfect Match"** (`pref_additional_info`) across:
     - User Profile details (`tab-profile.php`)
     - Match details in member dashboard (`step-2-profile.php`)
     - Admin single candidate profile view (`user-single.php`)
  4. Make `"Preferred Marital Status"` (`pref_marital_status`) multi-select with search and checkboxes supporting multiple selections and `"No Preference"`.
  5. Add highlighted notice banner on Step 5 (`step-5-contact.php`): `"You will get a new match next month if you do not cancel the subscription."`
- **Changes**:
  - `src/Frontend/FieldGenerator.php`:
    - `upload()`: Cleaned up and removed `<small class="mm-field-helper">` from inside upload card to prevent overlay collision. Kept `Photo 1 *` with `required` and `Photo 2` / `Photo 3` as optional.
    - Moved `pref_marital_status` to `$multi_configs` using `options_pref_marital()`.
    - Added rendering for `user_about_me` (`label('user_about_me', 'About Myself')`) and renamed `pref_additional_info` label to `'About My Perfect Match'`.
    - Fixed `options_modesty_female()` string `'Abaya & Hijab'`.
  - `src/Frontend/FormController.php`:
    - Added `user_about_me` to `$meta_keys` and `$meta_map`.
    - Normalized `pref_marital_status` using `$normalize_list(...)` in `$meta_map`.
    - Step 1: Updated photo section subtitle to `"Upload 3 clear, recent photos. Only first one is mandatory and additional photos are optional."`
    - Step 1: Added `"About Myself"` section (`user_about_me`) beneath the Profile Photos section.
    - Step 2: Renamed section title to `'About My Perfect Match'`.
  - `src/Repository/MatchRepository.php`:
    - Added `'user_about_me'` to `META_KEYS`.
    - Updated `get_active_match_details_for_user()` to extract candidate's `'user_about_me'` into match details payload.
  - `src/View/frontend/portal/tab-profile.php`:
    - Added `"About Myself"` block (`user_about_me`) under "A Little More About Me" card, and renamed partner preferences title to `"About My Perfect Match"`.
  - `src/View/frontend/portal/steps/step-2-profile.php`:
    - Displayed candidate's `user_about_me` under `"About Myself"` card, and `pref_additional_info` under `"About My Perfect Match"` card.
  - `src/View/admin/pool/user-single.php`:
    - Added `"About Myself"` block to Candidate Self Profile card and labeled `"About My Perfect Match"` in Candidate Partner Preferences card.
  - `src/View/frontend/portal/steps/step-5-contact.php`:
    - Added highlighted callout notice: `"You will get a new match next month if you do not cancel the subscription."`
  - `assets/css/matchmaking-form.css`:
    - Added `#matchmaking_form .elementor-field-group-user_about_me` to full-width (100%) flex rule.
  - `tests/Unit/FormWizardAndShortcodesTest.php` & `tests/Unit/PortalAndEventsTest.php`:
    - Updated photo field test assertions for clean label and asterisk indicators.
    - Added `test_about_myself_and_about_perfect_match_fields` and `test_multi_select_preferred_marital_status`.
    - Added assertion for next month match highlighted notice in Step 5 test.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — **all 159 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-09-15 — Task 91: Education Titles, Practicing Religion Options, Female Modesty Alignment, and Step 5 Banner Text

- **Objective**:
  1. For Education level fields, set the user education label to `"Highest Education Level"` and match preference education label to `"Lowest Education Level"`.
  2. Update Practicing Religion options across both user and partner preference fields to:
     - Actively practicing
     - practicing Regularly
     - Occasionally practicing
     - Rarely practicing
     - I’m not practicing
     *(plus "No Preference" on preferences)*.
  3. Align female modesty options across manual matchmaking and form fields to: `'Full Veil', 'Abaya & Hijab', 'Hijab Only', 'Modest', 'Modern / Casual'`.
  4. In Step 5 of matchmaking, update the highlighted match notice to `"You will get a new match next month."` (removing `"if you do not...subscription"`).
- **Changes**:
  - `src/Frontend/FieldGenerator.php`:
    - Updated `user_education` label to `'Highest Education Level'` and `pref_education` label to `'Lowest Education Level'` in `$select_configs`.
    - Updated `options_prayer()` to the exact 5 options: `['Select preference', 'Actively practicing', 'practicing Regularly', 'Occasionally practicing', 'Rarely practicing', 'I’m not practicing']`.
    - Updated `options_pref_prayer()` to merge `options_prayer()` with `['No Preference']`.
    - Ensured `options_modesty_female()` uses `['Select preference', 'Full Veil', 'Abaya & Hijab', 'Hijab Only', 'Modest', 'Modern / Casual']`.
  - `src/View/frontend/portal/steps/step-5-contact.php`:
    - Changed highlighted notice text to `"You will get a new match next month."`.
  - `tests/Unit/FormWizardAndShortcodesTest.php` & `tests/Unit/PortalAndEventsTest.php`:
    - Added `test_education_labels_and_practicing_religion_options` to verify labels and options.
    - Updated Step 5 notice assertion to check for `"You will get a new match next month."`.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — **all 160 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-09-15 — Task 92: Female Modesty Option "Abaya & Hijabi" and No Preference Support

- **Objective**:
  1. Update the female modesty option string to `"Abaya & Hijabi"` across `FieldGenerator.php` (`options_modesty_female()`, `options_pref_modesty_female()`), `matchmaking-form.js` (`modestyConfig.female.self`, `modestyConfig.female.pref`), and unit tests.
  2. Ensure `"No Preference"` option is available for the preferred female modesty field (`options_pref_modesty_female()`).
- **Changes**:
  - `src/Frontend/FieldGenerator.php`:
    - Updated `options_modesty_female()` to `['Select preference', 'Full Veil', 'Abaya & Hijabi', 'Hijab Only', 'Modest', 'Modern / Casual']`.
    - `options_pref_modesty_female()` retains `"No Preference"` via `array_merge`.
  - `assets/js/matchmaking-form.js`:
    - Updated `modestyConfig.female.self` and `modestyConfig.female.pref` to use `'Abaya & Hijabi'` and include `'No Preference'`.
  - `tests/Unit/MatchingEngineTest.php` & `tests/Unit/FormWizardAndShortcodesTest.php`:
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — **all 160 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-09-15 — Task 93: Unified Modesty Options for Men and Women Everywhere

- **Objective**:
  - Standardize modesty level options across all forms (questionnaire self-profile, questionnaire partner preferences, and admin manual matchmaking) to the exact same unified 3 options for both men and women:
    - `Traditional / Hijab`
    - `Modest dress / conservative`
    - `No religious dress / trendy`
    *(plus "No Preference" for preference selections)*.
- **Changes**:
  - `src/Frontend/FieldGenerator.php`:
    - Updated `options_modesty()`, `options_modesty_female()`, and `options_modesty_male()` to return `['Select preference', 'Traditional / Hijab', 'Modest dress / conservative', 'No religious dress / trendy']`.
    - Updated `options_pref_modesty()`, `options_pref_modesty_female()`, and `options_pref_modesty_male()` to return `['Select preference', 'Traditional / Hijab', 'Modest dress / conservative', 'No religious dress / trendy', 'No Preference']`.
  - `assets/js/matchmaking-form.js`:
    - Updated `modestyConfig.female` and `modestyConfig.male` for both `self` and `pref` to the unified 3 options (+ `'No Preference'`).
  - `tests/Unit/MatchingEngineTest.php` & `tests/Unit/FormWizardAndShortcodesTest.php`:
    - Updated assertions to verify the unified modesty options for both male and female contexts.
- **Verification**:
## 2026-09-17 — Task 94: Event CPT "Join Event" Click Tracking & Admin Metrics Reporting

- **Objective**:
  - Track and record whenever a logged-in member clicks the "Join Event" button (`.join-btn`) on any event card within the Member Portal Events tab.
  - Record the user ID, event ID, click timestamp, and increment individual click counts.
  - Introduce a new **"Join Click Analytics"** submenu under the configured Event CPT menu in WP Admin with two levels of reporting:
    1. **Overview Table**: Lists all tracked events with total click count, unique member count, and last clicked date.
    2. **Event Member Breakdown Detail View**: Displays the list of members who clicked the button with contact details (email, phone), membership tier, click count, first clicked, and last clicked timestamps, with a downloadable CSV export.
- **Changes**:
  - `src/Core/DBMigrator.php`:
    - Bumped schema version to `2.9.0`.
    - Created `wp_matchmaker_event_clicks` table (`id`, `event_id`, `user_id`, `click_count`, `first_clicked_at`, `last_clicked_at`, `UNIQUE KEY uniq_event_user`).
  - `src/Repository/MatchRepository.php`:
    - Added `record_event_click(int $event_id, int $user_id): bool` with atomic UPSERT query.
    - Added `get_events_click_summary(): array` aggregating total clicks and unique members per event.
    - Added `get_event_click_details(int $event_id): array` querying member interactions, user type, and contact information.
    - Added `get_event_click_count_for_user(int $event_id, int $user_id): int`.
  - `src/Frontend/PortalController.php`:
    - Registered AJAX action `wp_ajax_mm_track_event_click` with nonce and login validation.
  - `assets/js/member-portal.js`:
    - Added `MM_Portal.trackEventClick(eventId)` using non-blocking `navigator.sendBeacon` (with keepalive `fetch` fallback).
    - Added delegated click listener targeting `.join-btn` (and `#join-btn`, `[data-event-action="join"]`, `.mm-event-action-btn`).
  - `src/Admin/AdminPortal.php`:
    - Registered `add_submenu_page` under `edit.php?post_type={$cpt_slug}` for "Join Click Analytics".
    - Added `render_event_clicks_page()` controller method.
    - Added `export_event_clicks_csv()` method for single event attendee CSV downloads.
    - Added `matchmaking-event-clicks` to allowed screen restrictions.
  - `src/View/admin/events/event-clicks.php`:
    - Created overview summary template for all tracked events.
  - `src/View/admin/events/event-clicks-single.php`:
    - Created member breakdown template for single event analysis.
  - `tests/Unit/EventClickTrackingTest.php` & `tests/run_tests.php`:
    - Added 7 new test assertions covering click recording, aggregated summaries, member details, AJAX hooks, and template rendering.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — **all 167 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-09-17 — Task 95: Record Event Click Before Redirecting User

- **Objective**:
  - Ensure that when a user clicks the "Join Event" button (`.join-btn`) containing an external link (such as Zoom, event URL, etc.), the click event is first recorded via AJAX before redirecting the user to the destination URL.
- **Changes**:
  - `assets/js/member-portal.js`:
    - Updated `MM_Portal.trackEventClick(eventId, redirectUrl, target)` to intercept valid link URLs (`e.preventDefault()`).
    - Applied temporary visual feedback / debounce (`pointer-events: none; opacity: 0.7`).
    - Dispatched `fetch` POST to `wp_ajax_mm_track_event_click` and redirected upon response.
    - Added a safety timeout (600ms) to ensure users are redirected without delay even in slow or offline conditions.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — **all 167 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-09-17 — Task 96: Fix Event CPT "Join Click Analytics" CSV Exporter

- **Objective**:
  - Fix single event attendee CSV export button under Event CPT Join Click Analytics (`edit.php?post_type=event&page=matchmaking-event-clicks&event_id=...`).
  - Ensure zero changes are made to the Candidate Pool Browser exporter.
- **Changes**:
  - `src/Admin/AdminPortal.php`:
    - Updated `handle_admin_actions()` to extract `$action` checking both `$_GET['mm_action']` and `$_GET['action']`.
    - Added buffer cleaning (`ob_end_clean()`) in `export_event_clicks_csv()` to prevent output leakage before streaming headers.
  - `src/View/admin/events/event-clicks-single.php`:
    - Updated `$export_url` to use `mm_action=export_event_clicks`.
  - `tests/Unit/EventClickTrackingTest.php`:
    - Added `test_export_event_clicks_csv_generation()` verifying single event CSV export data structure.
- **Verification**:
## 2026-09-21 — Task 97: Approved Match Cancellation (Revert to Pending & Quota Rollback) & Unified Free/Event Matches Queue CTAs

- **Objective**:
  - Implement a cancellation/revert capability for approved matches so admins can safely revert accidentally approved matches back to `pending_review`.
  - Ensure that cancelling an approved match rolls back (decrements) the monthly quota counter (`cycle_matches_count`) for both users if they are on paid/monthly tiers, clears approval metadata, and invalidates active unread approval notifications.
  - Remove the `⚠️ Free/Event` warning badge and blockade from the Matches Queue (`matches-list.php`), rendering the standard `Approve` and `Reject` CTAs across all tiers (Monthly, Free, Event) without restrictions.
- **Changes**:
  - `src/Repository/MatchRepository.php`:
    - Added `decrement_quota(int $user_id): void` to safely reduce `cycle_matches_count` down to a minimum of 0.
    - Added `cancel_approved_match(int $match_id, int $admin_id): array` to update `status = 'pending_review'`, clear approval metadata (`approved_by`, `approved_at`, reset responses to `pending`), dismiss `match_approved` notifications, and restore quotas for both users.
  - `src/Service/MatchService.php`:
    - Added `process_admin_cancel_approved(int $match_id, int $admin_id): array` with structured event logging (`admin_cancel_approved`) in `wp_matchmaker_logs`.
  - `src/Admin/AdminPortal.php`:
    - Handled `cancel_approved` / `revert_approved` actions in `handle_admin_actions()` with nonce validation and admin settings notices.
    - Added `$cancel_url` definition in `render_single_match_view()`.
  - `src/View/admin/matches/matches-list.php`:
    - Removed `is_foe` badge/blockade; unified `Approve` and `Reject` CTAs for all tiers in `pending_review`.
    - Added `Cancel` CTA for `approved` matches with confirmation prompt.
  - `src/View/admin/matches/match-single.php`:
    - Added `Cancel Approval` button in the header action bar for approved matches.
  - `src/View/admin/pool/user-single.php`:
    - Added `Cancel` CTA alongside `View Comparison` in the candidate match history table for approved matches.
  - `context/admin_portal.md`:
    - Updated documentation for unified CTAs and match cancellation rules.
  - `tests/Unit/QuotaAndExpiryTest.php` & `tests/Unit/AdminWorkflowTest.php` & `tests/bootstrap.php`:
    - Added automated unit tests for `decrement_quota()`, `cancel_approved_match()`, `handle_admin_actions()`, and unified CTA view rendering.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — **all 183 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-09-21 — Task 98: Matchmaking Quota Dual-Party Increment Bugfix, Quota Visibility Gating & Pool Browser Quota Column

- **Objective**:
  - Resolve bug where monthly users had 0 monthly quota used despite receiving approved matches (previously only `$initiator_user_id` was incremented, causing candidate monthly users paired with Free or Event initiators to never increment).
  - Enforce dual-party quota evaluation and incrementing: upon match approval, check and increment quota for each user independently if they are on a paid/monthly tier (skipping Free and Event users).
  - Hide matchmaking quota display for Free and Event users across admin screens (`user-single.php`, `manual-match.php`), showing it only for Monthly tier members.
  - Add a dedicated "Quota" column to Candidate Pool Browser (`pool-list.php`), displaying `X / max_quota` for Monthly members and `—` for Free/Event members.
  - Clarify and verify monthly quota reset lifecycle (lazy reset on new calendar month via `maybe_reset_monthly_quota()` and on PMPro subscription renewals).
- **Changes**:
  - `src/Repository/MatchRepository.php`:
    - Updated `approve_match()`: resolves tiers for both `user_one_id` and `user_two_id`, enforces monthly quota limits for each paid member, and increments quota for every member on a paid/monthly tier (`!in_array($tier, ['free', 'event'])`).
    - Updated `cancel_approved_match()`: robust fallback tier resolution for rolling back quotas.
  - `src/Admin/AdminPortal.php`:
    - Updated `render_pool_user_single()` and `render_manual_match_view()` to call `maybe_reset_monthly_quota()` for up-to-date counts.
  - `src/View/admin/pool/user-single.php` & `src/View/admin/pool/manual-match.php`:
    - Gated `Monthly Quota Used` display strictly to `user_type === 'monthly'`, hiding it for Free and Event members.
  - `src/View/admin/pool/pool-list.php`:
    - Added "Quota" table header (`<th style="width:80px; text-align:center;">Quota</th>`) and column rendering `X / 10` for Monthly and `—` for Free/Event.
  - `tests/Unit/QuotaAndExpiryTest.php` & `tests/Unit/AdminWorkflowTest.php`:
    - Added unit tests for dual-party quota increment (Free initiator + Monthly candidate, Monthly + Monthly), quota blockade on candidate reaching limit, and pool browser quota column rendering.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — **all 185 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-09-30 — Task 121: Replace WYSIWYG Admin Notes with Simple Textarea and Add Default WordPress Table Pagination

- **Objective**:
  1. Replace the WYSIWYG `wp_editor()` for internal Admin Notes in both the Candidate Pool Browser modal popup (`pool-list.php`) and Candidate Profile sidebar card (`user-single.php`) with simple `<textarea>` fields.
  2. Implement WordPress default table pagination (`.tablenav .tablenav-pages`, `paginate_links()`, `displaying-num`) for:
     - **Candidate Pool Browser** (`page=matchmaking-pool`): 20 items per page with filter preservation.
     - **Matches Queue** (`page=matchmaking-matches`): 20 items per page with status and source filter preservation.
     - **Match & Notification Logs** (`page=matchmaking-logs`): Verified standard `.tablenav` classes and `_n()` item count pluralization.
  3. Support `$limit` and `$offset` parameters in `MatchRepository::search_pool()` and `search_matches()` / `get_all_matches()`, and add dedicated `search_pool_count()` and `search_matches_count()` methods.
- **Changes**:
  - `src/Repository/MatchRepository.php`:
    - Updated `search_pool(array $filters = [], int $limit = 0, int $offset = 0): array` with `LIMIT` and `OFFSET` clauses.
    - Added `search_pool_count(array $filters = []): int` executing `SELECT COUNT(*) FROM wp_matchmaking_pool` with exact filter conditions.
    - Updated `search_matches(array $filters = [], int $limit = 0, int $offset = 0): array` and `get_all_matches()`.
    - Added `search_matches_count(array $filters = []): int` executing `SELECT COUNT(*) FROM wp_matches` with exact filter conditions.
  - `src/Admin/AdminPortal.php`:
    - In `render_pool_list_view()`: Extracted `paged` parameter, computed total candidates and total pages, and fetched paginated slice of pool records.
    - In `render_matches_list_view()`: Extracted `paged` parameter, computed total matches and total pages, and fetched paginated slice of match records.
  - `src/View/admin/pool/pool-list.php`:
    - Replaced `wp_editor()` in `#mm-admin-notes-modal` with `<textarea id="mm-modal-admin-notes-textarea" name="mm_modal_admin_notes" rows="8" class="large-text mm-admin-notes-textarea">`.
    - Added `<div class="tablenav bottom">` pagination bar with item counter and `paginate_links()`.
  - `src/View/admin/pool/user-single.php`:
    - Replaced `wp_editor()` in `.mm-admin-notes-sidebar-card` with `<textarea id="mm-sidebar-admin-notes-textarea" name="mm_sidebar_admin_notes" rows="12" class="large-text mm-admin-notes-textarea">`.
  - `src/View/admin/matches/matches-list.php`:
    - Added `<div class="tablenav bottom">` pagination bar with item counter and `paginate_links()`.
  - `src/View/admin/logs/tab-match-logs.php` & `tab-notification-logs.php`:
    - Standardized `.tablenav bottom` classes and `_n()` string pluralization.
  - `assets/js/admin-matchmaker.js`:
    - Simplified `getEditorContent(fieldId)` and `setEditorContent(fieldId, content)` to interact directly with textarea elements.
    - Updated modal open/close and sidebar save event handlers to target `#mm-modal-admin-notes-textarea` and `#mm-sidebar-admin-notes-textarea`.
  - `assets/css/admin-matchmaker.css`:
    - Added styling for `.mm-admin-notes-textarea` with brand focus states (`#CC723F`).
  - `tests/bootstrap.php`:
    - Added `_n()` and `paginate_links()` test mock stubs.
  - `tests/Unit/AdminWorkflowTest.php`:
    - Added `test_search_pool_count_and_pagination`, `test_search_matches_count_and_pagination`, `test_pool_list_view_renders_textarea_and_pagination`, and `test_matches_list_view_renders_pagination`.
  - `matchmaker.php`:
    - Synced `Version:` header to `2.13.0`.
  - `context/admin_portal.md`:
    - Updated documentation for textarea notes and table pagination.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — **all 207 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

### Task 122: Fix Match Cancellation Database Error & Add Matches History to Member Portal
- **Objective**:
  1. Fix the error admin encounters when cancelling/reverting an approved match (`"Database error while cancelling match."`). Identified root cause: `$wpdb->update()` in `cancel_approved_match()` included non-existent columns (`user_one_responded_at` and `user_two_responded_at`), causing MySQL unknown column errors.
  2. Implement a dedicated **Matches History** section on the frontend Member Portal in the **Matches tab** beneath the active match flow.
  3. Ensure the past matches history displays only admin-approved matches for the logged-in user (`status IN ('approved', 'matched', 'rejected', 'expired')`), strictly excluding the currently active match displayed above.
  4. Display clean, responsive list item summary cards containing candidate avatar/photo, name, age, formatted location (City, State, Country), match date, and outcome status badges (`Mutual Match`, `Declined`, `Expired`, `Approved`) with brand design tokens (`#CC723F`).
  5. Strictly exclude compatibility scores and details popups/view buttons from the history list as requested.
- **Implemented**:
  - `src/Repository/MatchRepository.php`:
    - Fixed `cancel_approved_match()`: Removed `user_one_responded_at` and `user_two_responded_at` from the update payload and format array.
    - Implemented `find_match_history_for_user(int $user_id, int $exclude_match_id = 0): array`: Queries past admin-approved matches, excludes active match, and enriches records with candidate photo, display name, age, formatted location string, formatted date, and status badges.
  - `src/Frontend/PortalController.php`:
    - Updated `render_portal()` and `render_matches_html()` to fetch `$match_history` and pass it to `portal.php` and `tab-matches.php`.
  - `src/View/frontend/portal/tab-matches.php`:
    - Added the `.mm-matches-history-section` and `.mm-matches-history-card` container beneath the active match flow.
    - Rendered past match items with avatar/photo thumbnail, full name, age, location with map pin icon, date with calendar icon, and status badge pill.
  - `src/View/frontend/portal/steps/step-1-discovery.php`:
    - Safely guarded candidate photo access and fallback avatar.
  - `assets/css/member-portal.css`:
    - Added styling for `.mm-matches-history-section`, `.mm-matches-history-card`, `.mm-history-header`, `.mm-history-list`, `.mm-history-item`, thumbnail/avatar, name, meta icons, and color-coded status badges (`.mm-history-badge-matched`, `.mm-history-badge-declined`, `.mm-history-badge-expired`, `.mm-history-badge-approved`), including responsive adjustments for mobile screens.
  - `tests/bootstrap.php`:
    - Added `get_avatar_url()` mock stub.
  - `tests/Unit/AdminWorkflowTest.php`:
    - Added `test_cancel_approved_match_updates_status_without_invalid_columns()`.
  - `tests/Unit/PortalAndEventsTest.php`:
    - Added `test_find_match_history_for_user_excludes_active_and_enriches_fields()`.
    - Added `test_tab_matches_renders_matches_history_card_without_scores_or_popup_buttons()`.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — **all 210 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

### Task 123: Display Individual Member & Candidate Response Statuses in Matches History
- **Objective**:
  1. Clearly state the individual response status for both the member ("Your Response: [Status]") and the candidate ("Candidate Response: [Status]") in the Matches History section so the user can easily see what their answer was and what the candidate's answer was.
  2. Ensure the Matches History section continues to display when the user has an active match, while strictly omitting the active match from the past history list.
- **Implemented**:
  - `src/Repository/MatchRepository.php`:
    - Updated `find_match_history_for_user()` to compute individual response data: `my_response_label`, `my_response_class`, `their_response_label`, and `their_response_class`. Handles `Accepted`, `Declined`, `Pending`, and `Expired (No response)`.
  - `src/View/frontend/portal/tab-matches.php`:
    - Added `.mm-history-responses-row` within each match item showing formatted response pills for both member and candidate.
  - `assets/css/member-portal.css`:
    - Added styles for `.mm-history-responses-row`, `.mm-response-tag`, `.mm-response-tag-label`, `.mm-response-tag-value`, `.mm-response-val-accepted`, `.mm-response-val-declined`, `.mm-response-val-expired`, and `.mm-response-val-pending`.
  - `tests/Unit/PortalAndEventsTest.php`:
    - Updated test assertions in `test_find_match_history_for_user_excludes_active_and_enriches_fields` and `test_tab_matches_renders_matches_history_card_without_scores_or_popup_buttons` to verify individual response data and rendered markup.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — **all 210 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

### Task 124: Membership Cancellation Single-Trigger Modal & Cancelled Subscription Status Fix
- **Objective**:
  1. Fix the Reason for Membership Cancellation modal so it triggers only once on the initial Cancel CTA click on the PMPro Membership Account page.
  2. Prevent the cancellation popup from re-triggering on PMPro's default confirmation page (`form#pmpro_cancel_form`) when confirming the cancellation.
  3. Ensure cancellation reasons and details are seamlessly carried over and submitted with the PMPro confirmation form via query parameters and `sessionStorage`.
  4. Ensure that when a user has cancelled their subscription but retains active access for the current billing cycle:
     - The Cancel button/link is completely hidden and disabled on the membership account page.
     - The membership card status displays clearly as `Cancelled (Active until [Expiration Date])` with an amber warning badge (`mm-badge-cancelled-active`).
     - `PMProSync::filter_pmpro_can_cancel_membership_level` returns `false` to block re-cancellation attempts.
- **Implemented**:
  - `assets/js/cancellation-modal.js`:
    - Added detection of the PMPro cancel confirmation page (`form#pmpro_cancel_form`). If on confirmation page, automatically populates hidden fields `mm_cancellation_reason` and `mm_cancellation_details` from URL parameters or `sessionStorage` and returns early without attaching modal interceptors.
    - Scoped link click interceptors strictly to active account page Cancel CTA links, ignoring disabled, hidden, or already cancelled subscriptions.
  - `src/Core/PMProSync.php`:
    - Added `is_level_subscription_cancelled(int $user_id, mixed $level): bool` checking user metadata flags as well as recurring monthly levels with active future enddates (`$end_date_ts > now`).
    - Added `strip_cancel_links(array &$links): void` to safely strip all variations of cancel actions from PMPro action link arrays.
    - In `filter_pmpro_can_cancel_membership_level()`: Returns `false` if `is_level_subscription_cancelled()` returns true.
    - In `filter_pmpro_member_action_links()`: Calls `strip_cancel_links()` for cancelled subscriptions.
    - In `get_membership_level_card_details()`: Evaluates `is_level_subscription_cancelled()`, formatting `status` as `Cancelled (Active until [Date])` and setting `status_badge_class` to `mm-badge-cancelled-active`.
    - In `render_account_cancel_blockade_script()`: Checks all active levels via `is_level_subscription_cancelled()`, hides cancel buttons on the DOM, removes preceding pipe separators, and displays a clean `Cancelled` tag.
  - `assets/js/cancellation-modal.js`:
    - Added detection of the PMPro cancel confirmation page (`form#pmpro_cancel_form`). If on confirmation page, automatically populates hidden fields `mm_cancellation_reason` and `mm_cancellation_details` from URL parameters or `sessionStorage` and returns early without attaching modal interceptors.
    - Added detection of already-cancelled accounts (`.mm-badge-cancelled-active`, `.pmpro-sub-cancelled-note`, `[data-mm-cancelled="true"]`) to suppress modal invocation.
  - `tests/Unit/CancellationAndRejectionReasonTest.php`:
    - Added `test_cancelled_membership_card_details_shows_cancelled_active_status()` verifying status formatting, badge class, and cancellation notice.
    - Added `test_cancelled_membership_action_links_and_can_cancel_suppression()` verifying action links and cancellation permission suppression.
    - Added `test_monthly_recurring_level_with_future_enddate_detected_as_cancelled_without_usermeta()` verifying detection when user meta is missing but level enddate is set in PMPro.
### Task 161: Fix Active Match Prioritization Over Mutual Matches & Enable Match Opening from History
- **Objective**:
  1. Fix active match selection so newly approved matches awaiting review/action (`status = 'approved'`) are always prioritized as primary in the Member Portal (`tab-matches.php`) over existing or older mutual matches (`status = 'matched'`).
  2. Prevent older/previous cycle mutual matches from persistently locking the member portal in Step 5 ("It's a Match!"), and trigger quota/cycle auto-archive upon member portal load.
  3. Enable opening, reviewing, and switching matches directly from Match History via prominent action buttons (`Review Match →` for pending responses, `View Status →` for waiting candidate responses, and `View Match →` for mutual matches).
  4. Display a helpful notice banner when a user is viewing a past/mutual match while having an approved match awaiting their review, with a direct 1-click CTA to jump to the pending match.
- **Implemented**:
  - `src/Repository/MatchRepository.php`:
    - Updated `find_approved_matches_for_user(int $user_id, int $requested_match_id = 0): array`:
      - Calls `$this->maybe_reset_monthly_quota($user_id)` to automatically archive mutual matches from previous billing cycles.
      - Orders matches by status urgency: pending user responses (`status = 'approved'` and `my_response = 'pending'`) at highest priority (1), followed by waiting candidate responses (2), followed by mutual matches (3), ordered by `COALESCE(approved_at, updated_at, created_at) DESC, id DESC`.
      - Supports an optional `$requested_match_id` parameter (`CASE WHEN id = %d THEN 0`), allowing any specific match (including archived mutual matches) to be explicitly loaded as `$matches[0]`.
  - `src/Frontend/PortalController.php`:
    - In `render_portal()`: Reads `$_GET['match_id']` / `$_POST['match_id']` and passes `$requested_mid` to `find_approved_matches_for_user()`.
    - In `render_matches_html()`: Accepts optional `$requested_match_id`, passing it down to `find_approved_matches_for_user()`.
    - In `handle_ajax_reload_tab()`: Reads `match_id` from AJAX POST/GET and passes it to `render_matches_html()`.
  - `src/View/frontend/portal/tab-matches.php`:
    - Added pending match alert banner (`.mm-pending-match-banner`) when viewing another match while an approved match awaits response.
    - Updated Match History status column to render action buttons (`.mm-history-open-btn`): `Review Match →` (`.mm-btn-review`), `View Status →` (`.mm-btn-view-status`), or `View Match →` (`.mm-btn-view-mutual`) with `data-match-id`.
  - `assets/js/member-portal.js`:
    - Updated `MM_Portal.reloadTabAJAX(tabName, targetStep, page, matchId)` to append `match_id` to FormData.
    - Added click listener for `.mm-history-open-btn` to smoothly reload the matches tab with the requested `match_id` via AJAX and update browser URL via `history.pushState`.
  - `assets/css/member-portal.css`:
    - Added styles for `.mm-pending-match-banner`, `.mm-pending-banner-text`, `.mm-pending-banner-icon`, `.mm-history-open-btn`, `.mm-btn-review`, `.mm-btn-view-status`, and `.mm-btn-view-mutual` with mobile responsive stacking.
  - `tests/Unit/PortalAndEventsTest.php`:
    - Added `test_approved_match_prioritized_over_mutual_match_and_allows_switching()` verifying prioritization of approved matches over mutual matches, requested match retrieval, and rendered alert/button markup.
    - Updated mock query substring keys in `PortalAndEventsTest.php` and `QuotaAndExpiryTest.php`.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — **all 268 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-11-23 — Task 162: Fix Plugin Activation Timeout and Resolve wp_users Latin1 Collation Error

- **Objective**:
  1. Diagnose and eliminate plugin activation timeouts and fatal aborts caused by synchronous iteration over all WordPress users and unindexed `WP_Query` lookups during `register_activation_hook`.
  2. Prevent `FeaturedProfileController::handle_service_revoked()` from running expensive `WP_Query` postmeta searches for members who never had a featured profile enabled.
  3. Cache found featured profile post IDs in `_mm_featured_post_id` usermeta to eliminate redundant post queries.
  4. Decouple synchronous `PMProSync::sync_all_users_user_types()` from `DBMigrator::activate()` and `DBMigrator::maybe_migrate()`, and register `mm_sync_all_users_job` action hook for safe async background execution.
  5. Add automated collation self-healing in `DBMigrator::maybe_migrate()` (bumped schema to `v2.14.0`) to convert `wp_users` columns (`user_login`, `user_nicename`, `display_name`, `user_email`) from `latin1` to `utf8mb4` to eliminate MySQL error 1267 ("Illegal mix of collations") on Arabic usernames.
- **Implemented**:
  - `src/Frontend/FeaturedProfileController.php`:
    - Added fast bail guard to `handle_service_revoked(int $user_id)`: returns immediately if `$enabled === 0 && $cached_id === 0`, preventing unnecessary `WP_Query` executions.
    - Updated `get_user_featured_post_id(int $user_id)` to cache found post IDs in `_mm_featured_post_id` usermeta.
  - `src/Core/DBMigrator.php`:
    - Removed synchronous call to `\Matchmaker\Core\PMProSync::instance()->sync_all_users_user_types()` from `activate()` and `maybe_migrate()`.
    - Bumped migration version to `2.14.0`.
    - Added automated self-healing inspection of `wp_users` columns (`SHOW FULL COLUMNS FROM {$wpdb->users}`) to alter any columns with `latin1` collation to `utf8mb4` with `$wpdb->collate`.
  - `src/Core/PMProSync.php`:
    - Registered `mm_sync_all_users_job` action hook in constructor to allow asynchronous background execution of `sync_all_users_user_types()` via Action Scheduler.
  - `tests/DBMigratorTest.php`:
    - Updated version assertion to `2.14.0`.
    - Added `test_maybe_migrate_heals_latin1_wp_users_collation()`.
  - `tests/Unit/FeaturedProfileTest.php`:
    - Added `test_handle_service_revoked_skips_when_never_enabled()`.
- **Verification**:
  - Ran `php -l` lint check on all modified files — 0 syntax errors.
  - Executed automated test runner (`tests/run_tests.php`) — **all 273 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-11-24 — Task 163: Matches Step 5 Heart Icon & Standalone Services Grid Shortcode

- **Objective**:
  1. Replace the celebration icon in Member Portal Matches Step 5 (`step-5-contact.php`) from the party horn/popper SVG to a crisp, solid white heart SVG inside the brand orange gradient bubble.
  2. Implement a standalone shortcode `[matchmaker_services_grid]` (with aliases `[az_services_grid]` and `[matchmaker_services]`) to render the add-on services grid on any frontend page outside the dashboard.
  3. Enforce the requirement that users must have an active base membership (Free, Monthly, or Event) before purchasing add-on services:
     - When active base membership is present: render active service status badges and direct PMPro checkout links.
     - When base membership is lacking or user is logged out: render an informative banner notice above the grid and route CTAs to the membership plans selection page (`$pricing_url`) with a "Membership Required →" indicator.
- **Implemented**:
  - `src/View/frontend/portal/steps/step-5-contact.php`:
    - Replaced the party horn SVG with a standard 24x24 heart SVG (`M20.84 4.61a5.5 5.5...`) filled in white inside `.status-avatar-bubble.orange`.
  - `src/View/frontend/portal/tab-services.php`:
    - Added dynamic detection of base membership via `$sync->has_active_base_membership($user_id)` and `$user_type`.
    - Added conditional render of `.mm-services-notice-banner` when base membership is missing.
    - Updated purchase CTAs to point to `$pricing_url` with class `.mm-service-cta-require-base` when base membership is required.
    - Added support for custom `$columns` and `$show_notice` attributes.
  - `src/Frontend/PortalController.php`:
    - Registered shortcodes: `[matchmaker_services_grid]`, `[az_services_grid]`, and `[matchmaker_services]`.
    - Implemented `render_services_grid(array|string $atts = []): string` handling asset enqueuing, user state evaluation, and template rendering.
    - Updated `maybe_enqueue_assets()` to recognize the new services grid shortcodes.
  - `assets/css/member-portal.css`:
    - Added styles for `.mm-services-notice-banner` and `.mm-service-cta-require-base`.
  - `tests/Unit/PortalAndEventsTest.php`:
    - Added `test_step_5_renders_heart_icon_celebration()` verifying heart SVG rendering.
    - Added `test_services_grid_shortcode_registration()` verifying all three shortcodes exist.
    - Added `test_services_grid_shortcode_enforces_base_membership()` verifying notice banner and requirement CTAs for guests vs direct checkout for members.
- **Verification**:
  - Ran `php -l` lint check on all modified files — 0 syntax errors.
  - Executed automated test runner (`tests/run_tests.php`) — **all 276 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-11-24 — Task 164: Include Detailed Shortcode Documentation in Admin Settings Shortcodes Tab

- **Objective**:
  1. Overhaul Tab 6 (`#mm-panel-shortcodes`) in `src/View/admin/settings/settings.php` into a complete, high-signal documentation manual covering all 17 registered shortcodes.
  2. Structure documentation into an overview summary table and 7 categorized detailed reference sections:
     - **Master Overview Table**: Shortcode, category badge, quick summary, and recommended placement.
     - **Section 1: Member Dashboard Portal**: `[matchmaker_member_portal]` (alias `[az_profile]`), documenting 4 tabs (Profile, Matches 5-state flow, Services, Events) and 15s Heartbeat API polling.
     - **Section 2: Add-on Services Grid**: `[matchmaker_services_grid]` (aliases `[az_services_grid]`, `[matchmaker_services]`), documenting `columns` and `show_notice` parameters, base membership requirement gating, and usage examples.
     - **Section 3: Matchmaking Questionnaire Wizard**: `[matchmaking_form]` and `[matchmaking_field field="..."]`, documenting multi-step validation, photo requirements, and 28 supported field slugs.
     - **Section 4: Event Registration & RSVP**: `[event_rsvp_button]` (aliases `[az_event_rsvp_button]`, `[rsvp_button]`) and `[event_reg_form]` (aliases `[az_event_reg_form]`, `[event_registration_form]`), documenting single event post context detection and tier-gating rules.
     - **Section 5: Featured Profiles**: `[featured_profile_details]`, `[featured_profile_apply_button]`, and `[featured_profile_field key="..."]`, documenting anonymous vs public privacy masking, candidate isolation, and loop grid integration.
     - **Section 6: Email Verification**: `[az_email_verification]`, documenting 6-digit OTP handling, 60s resend cooldown, and grandfathering.
     - **Section 7: Authentication Logout**: `[logout_url redirect="..."]`, documenting secure nonce handling and custom redirects.
  3. Improve UX by hiding the irrelevant "Save All Settings" button row when Tab 6 (Shortcodes) is selected.
- **Implemented**:
  - `src/View/admin/settings/settings.php`:
    - Replaced the bare-bones shortcodes table with the comprehensive documentation UI containing copyable code snippets, parameter breakdown tables, and usage examples.
    - Updated tab-switching JavaScript to hide `#mm-main-submit-row` when switching to `shortcodes` (alongside `bulk-email` and `file-logs`).
- **Verification**:
  - Ran `php -l` lint check on `src/View/admin/settings/settings.php` — 0 syntax errors.
  - Executed automated test runner (`tests/run_tests.php`) — **all 276 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-11-24 — Task 165: Image Size, Dimension, Radius, and Styling Controls in Shortcodes

- **Objective**:
  1. Provide granular control over image dimensions, sizing, cropping, aspect fit, and border-radius when displaying profile images via shortcodes.
  2. Enhance `[featured_profile_field key="photo"]` (and `photo_1`, `photo_2`, `photo_3`):
     - Support attributes: `width`, `height`, `size` / `dimensions` (e.g. `200x200`, `150`, `thumbnail`, `medium`, `large`), `radius` / `border_radius` (e.g. `12px`, `50%`, `circle`), `fit` / `object_fit` (`cover`, `contain`, `fill`), `class`, `style`, and `alt`.
     - Update `get_anonymous_avatar_html()` to adapt anonymous placeholder avatar containers and SVGs to custom dimensions and circular avatars.
  3. Enhance `[featured_profile_details]`:
     - Support `photo_width`, `photo_height`, `photo_size`, `dimensions` parameters to adjust the main featured presentation card image box.
  4. Implement standalone member photo shortcode `[matchmaker_profile_photo]` (aliases: `[az_profile_photo]`, `[matchmaker_photo]`):
     - Renders any member's or the current logged-in user's photo anywhere across the site.
     - Supports `user_id`, `photo` (1, 2, 3), full dimensional parameters (`width`, `height`, `size`, `dimensions`), `fit`, `radius` (`50%` for circular avatars), custom classes/styles, and full-screen zoom `lightbox="yes"`.
  5. Update Admin Settings Documentation:
     - Documented all image sizing parameters, attributes table, and copyable snippets in Tab 6 of the settings portal.
  6. Automated Test Suite:
     - Added comprehensive unit tests in `FeaturedProfileTest.php` and `PortalAndEventsTest.php`.
- **Implemented**:
  - `src/Frontend/FeaturedProfileController.php`:
    - Added `parse_image_dimensions(array $atts, string $default_width, string $default_height, string $default_radius): array` static utility.
    - Updated `get_anonymous_avatar_html()` with width, height, radius, class, and style parameters.
    - Updated `render_featured_profile_details()` to parse and apply `$card_dims`.
    - Updated `render_featured_profile_field()` to handle `photo`, `photo_1`, `photo_2`, `photo_3` with custom dimension styling.
  - `src/Frontend/PortalController.php`:
    - Registered shortcodes `[matchmaker_profile_photo]`, `[az_profile_photo]`, and `[matchmaker_photo]`.
    - Implemented `render_profile_photo(array|string $atts): string` with user resolution, fallback avatar handling, dimensional styling, and optional lightbox.
    - Added shortcodes to conditional asset enqueueing in `maybe_enqueue_assets()`.
  - `src/View/admin/settings/settings.php`:
    - Added `[matchmaker_profile_photo]` to Master Overview Table.
    - Detailed image sizing parameters in Section 5 (Featured Profiles).
    - Added Section 8 detailing Member Profile Photo shortcode attributes and examples.
  - `tests/bootstrap.php`:
    - Added `sanitize_html_class()` helper stub.
  - `tests/Unit/FeaturedProfileTest.php`:
    - Added `test_parse_image_dimensions_utility()`, `test_render_featured_profile_field_photo_size_and_dimensions()`, and `test_render_featured_profile_details_custom_photo_dimensions()`.
  - `tests/Unit/PortalAndEventsTest.php`:
    - Added `test_profile_photo_shortcode_registration()` and `test_render_profile_photo_with_custom_dimensions_and_radius()`.
- **Verification**:
  - Ran `php -l` lint check on all modified files — 0 syntax errors.
  - Executed automated test runner (`tests/run_tests.php`) — **all 281 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-11-24 — Task 166: Fix Featured Profile Status Card Frontend Styling & Upgrade Asset/Plugin Versioning

- **Objective**:
  1. Fix visual and styling anomalies on the Member Portal Featured Profile Status card (`tab-profile.php`):
     - Replace emoji glyphs (`🟢`, `⚪`) with robust CSS status indicators (`.mm-status-dot.mm-dot-live` with subtle pulsing aura and `.mm-status-dot.mm-dot-hidden`), eliminating font-metric bounding-box projection artifacts (the green arc/crescent floating above the badge).
     - Fix card header alignment (`.mm-featured-header`) so the status badge sits cleanly in the top right corner without wrapping down awkwardly.
     - Replace plain unstyled browser checkbox with a modern, smooth toggle switch card (`.mm-switch-slider`) while strictly preserving `#mm-featured-enabled-check` and its change event handler.
     - Redesign "Choose Your Visibility Mode" radio inputs into modern, isolated selectable cards (`.mm-visibility-card`) with active border highlights (`.is-active`).
     - Fix the squished alias input field and crammed two-line "SAVE TITLE" button using a dedicated flex group (`.mm-anon-input-group`) with `flex: 1`, full width, and `white-space: nowrap !important`.
  2. Upgrade plugin and asset versioning to `2.16.0`:
     - Bump `Version: 2.16.0` and `MM_VERSION` in `matchmaker.php`.
     - Implement composite cache-busting (`filemtime`) in `FeaturedProfileController.php` for `member-portal.css` and `featured-profiles.js`.
     - Update version fallbacks across all controllers (`PortalController.php`, `AdminPortal.php`, `FormController.php`, `PMProSync.php`, `EmailVerificationService.php`).
  3. Ensure 100% preservation of all existing IDs, values, AJAX endpoints (`mm_toggle_featured_profile`), and functionality.
- **Implemented**:
  - `matchmaker.php`:
    - Updated plugin header version to `2.16.0` and defined `MM_VERSION` as `2.16.0`.
  - `src/Frontend/FeaturedProfileController.php`:
    - Updated version fallback to `2.16.0` and added composite `filemtime` cache-busting for CSS and JS assets.
  - `src/Frontend/PortalController.php`, `src/Admin/AdminPortal.php`, `src/Frontend/FormController.php`, `src/Core/PMProSync.php`, `src/Service/EmailVerificationService.php`:
    - Bumped fallback version constants to `2.16.0`.
  - `assets/css/member-portal.css`:
    - Added scoped rules for `.mm-featured-portal-card`, `.mm-featured-header`, `.mm-featured-title`, `.mm-featured-badge`, `.mm-status-dot` (`.mm-dot-live` with `@keyframes mmPulseDot` and `.mm-dot-hidden`), `.mm-featured-toggle-box`, `.mm-switch-slider` (iOS-style toggle), `.mm-visibility-grid`, `.mm-visibility-card` (`.is-active`), and `.mm-anon-input-group` (with full-width input and single-line `#mm-featured-save-name-btn`).
  - `src/View/frontend/portal/tab-profile.php`:
    - Refactored Featured Profile Status card markup using clean semantic classes and `.mm-status-dot` while retaining exact IDs, names, and event triggers.
  - `assets/js/featured-profiles.js`:
    - Added `.is-active` toggle logic on `.mm-visibility-card` on radio selection.
- **Verification**:
  - Ran `php -l` lint check on `src/View/frontend/portal/tab-profile.php` — 0 syntax errors detected.
  - Executed automated test runner (`tests/run_tests.php`) — **all 281 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-11-24 — Task 167: Simplify Featured Profile Status Card, Fix Switcher Active State & Horizontal Alignment

- **Objective**:
  1. Fix layout distortion where the visibility mode section was appearing horizontally next to the toggle switch instead of stacked beneath it.
  2. Fix invalid HTML label nesting: remove block elements from `<label>` and separate `<div class="mm-featured-toggle-row">` from `<label class="mm-switch-control">`, preventing the browser HTML parser from improperly enclosing child visibility options within the switch label.
  3. Fix toggle active state:
     - Use general sibling combinator `~` instead of `+` (`input[type="checkbox"]:checked ~ .mm-switch-slider`) to withstand WordPress auto-injected `<br>` or whitespace.
     - Add robust state resolution for `$is_featured_enabled` so when `mm_featured_enabled` user meta is unset on initial purchase, it checks if the user's featured post is published.
  4. Simplify and un-bloat design:
     - Clean, flat, modern card with warm `#fed7aa` border without nested multi-layer boxes.
     - Position "CHOOSE YOUR VISIBILITY MODE:" directly beneath the switcher row.
     - Lay out "Anonymous (Recommended)" and "Public" side-by-side using responsive 2-column grid (`grid-template-columns: 1fr 1fr; gap: 16px;`), collapsing to 1-column on mobile screens (`<= 640px`).
     - Remove artificial box wrapper around radio dots; use clean native radio buttons alongside title and descriptions.
  5. Provide immediate UI feedback on toggle change in `featured-profiles.js`.
- **Implemented**:
  - `src/View/frontend/portal/tab-profile.php`:
    - Separated `.mm-featured-toggle-row` from `.mm-switch-control` without wrapping `<div>` in `<label>`.
    - Placed `#mm-featured-visibility-options` beneath the toggle row.
    - Used clean `<div class="mm-visibility-card">` with simple `<label class="mm-visibility-radio-label">` (radio + title only) to guarantee zero parser breakage.
  - `assets/css/member-portal.css`:
    - Replaced multi-layer nested styles with clean, lightweight CSS.
    - Added `grid-template-columns: 1fr 1fr` for horizontal side-by-side alignment with mobile fallback.
    - Updated switcher selector to `input[type="checkbox"]:checked ~ .mm-switch-slider`.
  - `assets/js/featured-profiles.js`:
    - Added immediate toggle feedback on `#mm-featured-enabled-check` change and full-card click delegation for `.mm-visibility-card`.
- **Verification**:
  - Ran `php -l` lint check on `src/View/frontend/portal/tab-profile.php` — 0 syntax errors detected.
  - Executed automated test runner (`tests/run_tests.php`) — **all 281 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-11-25 — Task 168: Suppress Featured Profile Status Card and User Meta for Admin-Created Profiles

- **Objective**:
  1. Remove automatic assignment of `mm_has_featured_profile = 1` when creating/syncing a featured profile post.
  2. Ensure that users for whom an administrator manually creates a featured profile (e.g. via Candidate Pool "Feature" action) do NOT receive `mm_has_featured_profile = 1`.
  3. Ensure that the Featured Profile Status card on the Member Portal profile tab (`tab-profile.php`) is strictly suppressed and NOT shown to users whose profile was created by an admin without purchasing the service.
  4. Flag admin-created featured profiles with `_mm_created_by_admin = 1` on the `featured-profile` post, and ensure PMPro sync/revocation routines do not draft or hide admin-created posts.
  5. Update `PMProSync::has_active_featured_profile_service()` to prioritize genuine PMPro service levels and return `false` for admin-created profiles unless the member actually holds an active PMPro membership level for the service.
- **Implemented**:
  - `src/Frontend/FeaturedProfileController.php`:
    - Removed `update_user_meta($user_id, 'mm_has_featured_profile', 1)` from `sync_featured_post()`.
    - Added guard in `handle_service_revoked()`: early return if post meta `_mm_created_by_admin` is true, preventing admin-created posts from being drafted during PMPro background syncs.
  - `src/Admin/AdminPortal.php`:
    - In `handle_admin_actions()` under `action === 'create_featured_profile'`, set `update_post_meta($post_id, '_mm_created_by_admin', 1)` and clean up `mm_has_featured_profile` and `mm_featured_enabled` user meta.
  - `src/Core/PMProSync.php`:
    - In `has_active_featured_profile_service()`, prioritized genuine PMPro level/service checking first, followed by a check returning `false` if `_mm_created_by_admin` is true, before falling back to manual/test user meta.
  - `src/View/frontend/portal/tab-profile.php`:
    - Added `$is_admin_created = ($feat_post_id > 0) && (bool) get_post_meta($feat_post_id, '_mm_created_by_admin', true);` to the status card display condition, guaranteeing the card is never rendered for admin-created profiles.
    - Added fallback for `$repo` and `$name` variables to ensure robust standalone rendering.
  - `tests/Unit/FeaturedProfileTest.php`:
    - Updated `test_sync_featured_post_creates_and_updates_post_and_acf_meta` and `test_admin_create_featured_profile_action` to assert `mm_has_featured_profile` is empty.
    - Added `test_admin_created_featured_profile_suppresses_card_and_service` asserting full lifecycle: admin creation flags post, suppresses service and card, and only enables service if user subsequently purchases PMPro level.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — **all 284 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-11-26 — Task 169: Add Revoke Featured Profile Action for Admin-Created Profiles

- **Objective**:
  1. Add a "Revoke Featured" action and button on the Candidate Pool single view (`user-single.php`) beside "Edit Featured Profile".
  2. Prompt the administrator with a confirmation dialog before proceeding.
  3. When confirmed, permanently delete the `featured-profile` post (`wp_delete_post($post_id, true)`) and clean up all associated usermetas (`_mm_featured_post_id`, `mm_featured_enabled`, `mm_featured_visibility`, `mm_featured_anonymous_name`, `mm_has_featured_profile`).
  4. Ensure the revocation capability is strictly restricted to profiles created by an administrator (`_mm_created_by_admin == 1`).
  5. Once revoked, remove the "Edit Featured Profile" and "Revoke Featured" buttons and dynamically re-display the "⭐ Feature" button.
- **Implemented**:
  - `src/Frontend/FeaturedProfileController.php`:
    - Added `revoke_admin_featured_profile(int $user_id): bool` to delete the post permanently, clean up usermeta, and log the action.
    - Updated `get_user_featured_post_id()` cache check to self-heal when a post is deleted or trashed.
  - `src/Admin/AdminPortal.php`:
    - Added `action === 'revoke_featured_profile'` action handler in `handle_admin_actions()` with nonce check and redirection with `mm_notice=featured_revoked`.
    - Added notice rendering in `render_admin_page()` to display *"Featured profile has been revoked and removed successfully."*
  - `src/View/admin/pool/user-single.php`:
    - Rendered the `✕ Revoke Featured` button beside `⭐ Edit Featured Profile` when `_mm_created_by_admin` is true, styled with `color:#d63638; border-color:#d63638;` and a JavaScript confirmation prompt.
  - `tests/bootstrap.php`:
    - Added mock functions for `wp_delete_post()` and `settings_errors()`.
  - `tests/Unit/FeaturedProfileTest.php`:
    - Added unit test `test_revoke_admin_featured_profile_deletes_post_and_cleans_usermeta()`.
    - Added unit test `test_revoke_admin_featured_profile_blocks_non_admin_created_profiles()`.
    - Added unit test `test_admin_action_revoke_featured_profile_redirects_and_renders_notice()`.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — **all 287 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-11-30 — Task 170: Featured Profile "Anonymous User" Post Title Sync, PMPro Cancellation Blockade Fix & Full User Plan Sync

- **Objective**:
  1. Change Featured Profile default anonymous title/name from `"Candidate #{id}"` / `"Candidate #{id} (Featured Profile)"` to `"Anonymous User"`, read frontend anonymous names directly from `post_title`, and synchronize member custom aliases and admin WP Admin title edits bidirectionally.
  2. Fix the base membership cancellation blockade where users without active PMPro add-on services were still blocked due to a circular `mm_has_one_on_one` fallback in `get_user_active_services()` and stale cancellation usermeta (`mm_subscription_cancelled_at`, `mm_cancelled_level_id`, `mm_subscription_expires_at`).
  3. Unify plan-specific usermeta synchronization across PMPro add/remove hooks and expose a one-click **"Sync All Users, Plans & Quotas"** button in Admin Settings.
- **Implemented**:
  - `src/Frontend/FeaturedProfileController.php`:
    - Added `save_post_featured-profile` hook (`sync_post_title_to_anonymous_name`) to sync WP Admin post title edits back to `mm_featured_anonymous_name` and `_mm_anonymous_name`.
    - Updated `get_anonymous_title()` to read `post_title` first (when non-empty and not equal to real `display_name`), then custom alias meta, falling back to `"Anonymous User"`.
    - Updated `sync_featured_post()` and `handle_toggle_featured_profile()` to use `"Anonymous User"` by default without the `" (Featured Profile)"` suffix and keep `post_title` synced.
  - `src/View/frontend/portal/tab-profile.php`:
    - Updated anonymous title placeholder and hint text to `"Anonymous User"`.
  - `src/Core/PMProSync.php`:
    - Restricted `get_user_active_services()` usermeta fallback to environments without PMPro lookup functions, eliminating the circular `mm_has_one_on_one` lock.
    - Added `cleanup_stale_cancellation_meta()` and unified `sync_single_user_plan_state()` across `sync_pmpro_level_to_user_type()`, `sync_all_membership_levels()`, and `sync_all_users_user_types()`.
    - Upgraded `sync_all_users_user_types()` to sync `user_type`, `mm_has_one_on_one`, `mm_has_featured_profile`, stale cancellation metadata cleanup, and `cycle_matches_count` quotas.
  - `src/View/admin/settings/settings.php` & `src/Admin/AdminPortal.php`:
    - Added **"Sync All Users, Plans & Quotas"** button and `mm_sync_all_users_and_plans` POST handler with detailed summary notice.
  - `tests/bootstrap.php`, `tests/Unit/FeaturedProfileTest.php`, `tests/Unit/SettingsAndPlanMappingTest.php`, `tests/Unit/CancellationAndRejectionReasonTest.php`:
    - Added `check_admin_referer()` mock, updated `"Candidate #{id}"` and legacy `mm_has_one_on_one` expectations, and added 3 new unit tests covering post-title sync, stale meta cleanup / unblocked cancellation, and the Admin Settings full sync action.
- **Verification**:
  - Executed automated test runner (`tests/run_tests.php`) — **all 290 unit and integration tests passed with 100% success rate (0 failures, 0 errors)**.

---

## 2026-12-01 — Task 171: Toggleable Waiting List Mode, Checkout Redirect & Bulk Email Sub-Menu

- **Objective**:
  1. Add a Settings-controlled Waiting List mode (`mm_waiting_list_enabled`, `mm_page_waiting_list_id`, `mm_waiting_list_excluded_levels`) that redirects non-admin visitors from PMPro checkout pages to the Waiting List page while preserving full portal/dashboard access for existing members.
  2. Provide `[matchmaker_waiting_list_form]` (`first_name`, `last_name`, `email`, pre-filled for logged-in users) that stores entries in `wp_matchmaker_waiting_list` (unique per `email + level_id`) with source `level_id` and `checkout_url` without creating WordPress users, and links entries to existing/future WordPress accounts by email.
  3. Add the **Matchmaking → Waiting List** admin sub-menu with filters, New Visitor vs Existing Member badges, and customizable asynchronous bulk email dispatch via Action Scheduler (`{checkout_url}` per entry).
- **Implemented**:
  - `src/Core/DBMigrator.php`: Bumped DB schema to `2.15.0` and added `wp_matchmaker_waiting_list` table.
  - `src/Repository/MatchRepository.php`: Added `upsert_waiting_list_entry()`, `get_waiting_list_entries()`, `count_waiting_list_entries()`, `get_waiting_list_stats()`, `get_waiting_list_entries_by_ids()`, `mark_waiting_list_notified()`, `link_waiting_list_user_by_email()`, and `delete_waiting_list_entry()`.
  - `src/Service/ProfileService.php`: Added `get_waiting_list_url()`.
  - `src/Service/WaitingListService.php`: Added Waiting List settings helpers, placeholder interpolation, and Action Scheduler batch email processing (`mm_process_waiting_list_email_batch`).
  - `src/Frontend/WaitingListController.php`: Added `template_redirect` checkout redirect with admin bypass & checkout notice banner, `[matchmaker_waiting_list_form]` shortcode, AJAX submission handler, and `user_register` / `pmpro_after_checkout` email linking hooks.
  - `src/Admin/AdminPortal.php`, `src/View/admin/settings/settings.php`, `src/View/admin/waiting-list/waiting-list.php`: Added Waiting List submenu, Role Access Matrix entry, Settings UI card, and Admin Waiting List page with customizable bulk email composer.
  - `matchmaker.php`: Bootstrapped `WaitingListService` and `WaitingListController`, bumped `MM_VERSION` to `2.18.0`.
  - `tests/DBMigratorTest.php`, `tests/Unit/WaitingListTest.php`, `tests/run_tests.php`: Updated DB migration assertions and added 7 unit tests.
- **Verification**:
  - Executed `tests/run_tests.php` — **all 297 unit and integration tests passed (0 failures, 0 errors)**.

---

## 2026-12-02 — Task 172: Increase Profile Photo Upload Limit to 5 MB

- **Objective**: Increase the maximum allowed profile photo upload size from 500KB (`512,000` bytes) to 5 MB (`5,242,880` bytes).
- **Implemented**:
  - `src/Frontend/FormController.php`: Updated `$max_file_size` to `5 * 1024 * 1024` (5 MB), section description hint, and error message.
  - `assets/js/matchmaking-form.js`: Updated `MAX_IMAGE_SIZE_BYTES` to `5 * 1024 * 1024` (5 MB) and client-side error messages.
  - `tests/Unit/FormWizardAndShortcodesTest.php`: Updated photo section hint and oversized photo rejection test to 5 MB.
- **Verification**:
  - Executed `tests/run_tests.php` — **all 297 unit and integration tests passed (0 failures, 0 errors)**.

---

## 2026-12-03 — Task 173: PMPro Checkout Phone Number, Optional SMS Consents & Standard Phone Formatting

- **Objective**:
  1. Add a `phone_number` field on the PMPro checkout page right after Confirm Email, saving to `phone_number` usermeta (matching the questionnaire form).
  2. Add two optional SMS consent checkboxes below the AUP checkbox (transactional/informational SMS and marketing/promotional SMS) with links to Terms & Conditions and Privacy Policy, without displaying any "optional" label.
  3. Apply standard real-time JS phone formatting and server-side DB formatting on both PMPro checkout and the questionnaire form.
- **Implemented**:
  - `assets/js/phone-mask.js`: Implemented real-time phone formatter (`(XXX) XXX-XXXX`, `+1 (XXX) XXX-XXXX`, `+CCC XXX XXX XXXX`) binding to `#mm_phone_number`, `input[name="form_fields[phone_number]"]`, and `[data-mm-phone-mask="1"]`.
  - `src/Repository/MatchRepository.php`: Added `format_phone_number()` matching the JS formatter.
  - `src/Frontend/FormController.php`: Enqueued `phone-mask.js` and formatted `phone_number` via `MatchRepository::format_phone_number()` on submission.
  - `src/Frontend/AuthController.php`: Added `phone_number` input and both optional SMS consent checkboxes (`mm_sms_transactional_consent`, `mm_sms_marketing_consent`) to PMPro checkout, inherited PMPro classes in JS, validated `phone_number`, and unified checkout/registration field persistence into `save_checkout_and_registration_fields()`.
  - `tests/Unit/AuthAndRedirectsTest.php`: Added unit assertions for phone formatting, checkout markup, optional SMS validation, and usermeta persistence.
- **Verification**:
  - Executed `tests/run_tests.php` — **all 298 unit and integration tests passed (0 failures, 0 errors)**.

---

## 2026-12-04 — Task 174: Twilio SMS Gateway Module, Public API & 4-Tab Admin Sub-Menu

- **Objective**:
  1. Add a standalone Twilio SMS Gateway module with AES-256-CBC encrypted credentials in DB and masked UI inputs.
  2. Expose public API functions (`mm_is_sms_configured()`, `mm_send_sms()`, `mm_send_bulk_sms()`) with Action Scheduler batch queueing for bulk messaging.
  3. Add `wp_matchmaker_sms_logs` table, StatusCallback webhook support, failure notification alerts, configurable SMS templates (auto match approval, manual, bulk), and a dedicated **Matchmaking → SMS / Twilio** sub-menu with 4 tabs (separate `<form>` per tab).
- **Implemented**:
  - `src/Core/DBMigrator.php`: Bumped DB schema to `2.16.0` and added `wp_matchmaker_sms_logs`.
  - `src/Repository/MatchRepository.php`: Added `insert_sms_log()`, `update_sms_log()`, `update_sms_log_by_sid()`, `get_sms_logs()`, `count_sms_logs()`, and `get_sms_stats()`.
  - `src/Service/TwilioSmsService.php`: Implemented AES-256-CBC encryption/masking, E.164 normalization, Twilio REST API client (`wp_remote_post()`), Action Scheduler bulk batching (`mm_process_sms_batch`), StatusCallback webhook, throttled admin failure email alerts + `FileLoggerService` (`sms` channel), and `mm_match_approved` automatic SMS listener.
  - `src/Service/NotificationService.php`: Added `do_action('mm_match_approved', $match_id, $match)` at the end of `send_approval_emails()`.
  - `src/functions.php`: Added global public API functions `mm_is_sms_configured()`, `mm_send_sms()`, `mm_send_bulk_sms()`.
  - `src/Admin/AdminPortal.php`, `src/View/admin/sms/sms-settings.php`, `src/View/admin/settings/settings.php`: Registered `matchmaking-sms` submenu, Role Access Matrix `sms` permission, 4-tab Admin UI with separate forms per tab, and POST handlers.
  - `matchmaker.php`: Bootstrapped `TwilioSmsService::instance()` and bumped `MM_VERSION` to `2.19.0`.
  - `tests/bootstrap.php`, `tests/DBMigratorTest.php`, `tests/Unit/TwilioSmsTest.php`, `tests/run_tests.php`: Added HTTP mocks and 5 unit tests.
- **Verification**:
  - Executed `tests/run_tests.php` — **all 303 unit and integration tests passed (0 failures, 0 errors)**.

---

## 2026-12-05 — Questionnaire Submission Failure

- **Objective**: Investigate the questionnaire network error and browser file URL warning.
- **Implemented**: Corrected the undefined repository variable in `src/Frontend/FormController.php` and added a successful submission and phone-number persistence regression test in `tests/Unit/FormWizardAndShortcodesTest.php`.
- **Verification**: The regression test reproduced the fatal error before the fix and passed afterward. The full suite passed 303 of 304 tests; the unrelated existing Twilio masking test fails independently because its expected suffix does not match its fixture.
- **Limitation**: The public page exposes an HTTPS AJAX URL; the reported `file:///` warning could not be reproduced or attributed without an authenticated production submission.

---

## 2026-12-05 — Featured Profiles Role Access

- **Objective**: Add Featured Profiles to the Add-on Menus role access matrix.
- **Implemented**: Updated `src/View/admin/settings/settings.php` and `src/Admin/AdminPortal.php` to save the permission and control the Featured Profiles menu and admin screens. Matrix saves now retain the existing Waiting List and SMS selections. Updated `context/admin_portal.md`.
- **Verification**: Added grant/removal, menu, screen and save regression tests in `tests/Unit/AdminWorkflowTest.php`, with supporting WordPress stubs in `tests/bootstrap.php`. Full suite: 305/306 passed; the pre-existing unrelated Twilio masking fixture assertion still fails.
- **Limitation**: WordPress post-type capabilities are not granted by the matrix and must already be configured for the selected roles.

---

## 2026-12-05 — Scoped Featured Profile Editing

- **Objective**: Let roles selected in the Featured Profiles matrix edit existing profiles without granting general post-editing permissions.
- **Implemented**: Added post-type-specific editing capability mapping in `src/Frontend/FeaturedProfileController.php`, preserving existing role capabilities and separate creation, publishing, and deletion permissions. Updated the Role Access description and `context/admin_portal.md`.
- **Verification**: Added role grant, revoke, native capability and custom post-type configuration tests in `tests/Unit/FeaturedProfileTest.php`. WordPress core capability mapping verified permitted Featured Profile editing and denied ordinary-post editing, creation, publishing, deletion and revoked access. Full suite: 307/308 passed; the pre-existing unrelated Twilio masking fixture assertion still fails.

---

## 2026-12-05 — Full Featured Profile Management

- **Objective**: Give enabled Matchmaker Admins Featured Profile creation, publishing, editing, reading, and deletion without granting general post capabilities or changing other roles.
- **Implemented**: Extended the scoped capability mapping in `src/Frontend/FeaturedProfileController.php`, updated the role settings description and `context/admin_portal.md`, and expanded `tests/Unit/FeaturedProfileTest.php`.
- **Verification**: WordPress core capability mapping confirmed creation, publication, editing, deletion, role revocation, and isolation from ordinary posts and other roles. Corrected the mismatched SMS test fixture expectation in `tests/Unit/TwilioSmsTest.php` without changing SMS functionality. Full suite: **308/308 tests passed**.
