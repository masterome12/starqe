<?php
require_once 'config/config.php';
require_once 'includes/assistant_chats.php';
requireLogin();
$pageTitle  = 'Assistant';
$activePage = 'assistant';
// Page-specific stylesheet via the header's existing hook, cache-busted
// the same way style.css is.
$extraHead  = '<link rel="stylesheet" href="' . asset('css/assistant.css') . '">';
include 'includes/header.php';
include 'includes/sidebar.php';
?>

<div class="with-sidebar">
  <div class="ai-page">
    <aside class="ai-side" id="ai-side" aria-label="Your chats">
      <button type="button" class="btn btn-sm btn-outline-secondary w-100" id="ai-new"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New chat</button>
      <h2 class="ai-side-hd">Your chats</h2>
      <div class="ai-past-list" id="ai-past-list"></div>
    </aside>
    <?php /* data-latest: the chat to reopen when this tab has none of its own. */ ?>
    <div class="ai-stage is-hero" id="ai-stage" data-user="<?= currentUserId() ?>" data-latest="<?= aiChatLatest(currentUserId()) ?>">

      <!-- Narrow screens only; wider ones show the list beside the chat. -->
      <div class="ai-bar">
        <button type="button" class="btn btn-sm btn-outline-secondary" id="ai-past" aria-expanded="false" aria-controls="ai-side"><i class="bi bi-clock-history me-1" aria-hidden="true"></i>Chats</button>
      </div>

      <div class="ai-hero">
        <h1 class="ai-title">Ask about stations and bookings</h1>
        <p class="ai-sub">Type a question, or start with one of these.</p>
        <div class="ai-hero-cards">
          <button type="button" class="ai-hero-card" data-ai-send="Book the nearest station">Book the nearest station</button>
          <button type="button" class="ai-hero-card" data-ai-send="Find a DC fast charger">Find a DC fast charger</button>
        </div>
      </div>

      <!-- Live region so a screen reader announces replies as they land. -->
      <div class="ai-thread" id="ai-thread" role="log" aria-live="polite" aria-label="Conversation"></div>

      <div class="ai-chips" id="ai-chips">
        <?php if (isAdmin()): ?>
        <button type="button" class="ai-chip">All bookings</button>
        <button type="button" class="ai-chip">List of users</button>
        <button type="button" class="ai-chip">All reports</button>
        <button type="button" class="ai-chip">History logs</button>
        <button type="button" class="ai-chip">Coverage summary</button>
        <button type="button" class="ai-chip">Where should we build next?</button>
        <button type="button" class="ai-chip">What is the best plan for Pasig to be efficient?</button>
        <button type="button" class="ai-chip">What are the problems in Manila?</button>
        <button type="button" class="ai-chip">Make a 5 year plan for Pasig</button>
        <button type="button" class="ai-chip">How much would 5 stations cost?</button>
        <button type="button" class="ai-chip">What assumptions are you using?</button>
        <?php endif; ?>
        <button type="button" class="ai-chip">Show all stations</button>
        <button type="button" class="ai-chip">Stations near me</button>
        <button type="button" class="ai-chip">My bookings</button>
        <button type="button" class="ai-chip">How much per kWh?</button>
        <button type="button" class="ai-chip">How does the map get its data?</button>
        <button type="button" class="ai-chip">Summary of the map data</button>
        <button type="button" class="ai-chip">My saved stations</button>
        <button type="button" class="ai-chip">Cancel a booking</button>
        <button type="button" class="ai-chip">What can you do?</button>
      </div>

      <!-- Worded for what this assistant actually is. Prices and
           availability are read straight from the database, so the honest
           caveat is about misreading a request, not about inventing
           facts — claiming it "may be inaccurate" would understate the
           data and overstate the risk. -->
      <div class="ai-notice" id="ai-notice">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        <p>Station details, prices and availability come live from STARQE. The assistant can still misread an unusual request, so review a booking before you confirm it.</p>
        <button type="button" aria-label="Dismiss notice">&times;</button>
      </div>

      <div class="ai-composer">
        <label for="ai-input" class="visually-hidden">Ask the assistant</label>
        <textarea id="ai-input" data-no-count rows="1" maxlength="500" placeholder="For example: cheapest charger in Makati" autocomplete="off"></textarea>
        <button type="button" class="ai-send" id="ai-send" aria-label="Send message">
          <i class="bi bi-arrow-up" aria-hidden="true"></i>
        </button>
      </div>

      <p class="ai-foot">STARQE Assistant &middot; nothing is booked until you confirm it.</p>
    </div>
  </div>
</div>

<?php include 'includes/footer.php'; ?>
<script src="<?= asset('js/assistant.js') ?>"></script>
