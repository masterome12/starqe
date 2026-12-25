<?php
require_once 'config/config.php';
requireLogin();
$pageTitle  = 'Assistant';
$activePage = 'assistant';
$settings   = getSettings();
// Page-specific stylesheet via the header's existing hook, cache-busted
// the same way style.css is.
$extraHead  = '<link rel="stylesheet" href="' . BASE_URL . '/assets/css/assistant.css?v='
            . (@filemtime(__DIR__ . '/assets/css/assistant.css') ?: time()) . '">';
include 'includes/header.php';
include 'includes/sidebar.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<meta name="csrf"     content="<?= csrf() ?>">

<div class="with-sidebar">
  <div class="ai-page">
    <!-- Decorative only; hidden from assistive tech. -->
    <div class="ai-orbs" aria-hidden="true">
      <div class="ai-orb o1"></div><div class="ai-orb o2"></div><div class="ai-orb o3"></div>
      <div class="ai-orb o4"></div><div class="ai-orb o5"></div><div class="ai-orb o6"></div>
    </div>

    <div class="ai-stage is-hero" id="ai-stage">

      <div class="ai-hero">
        <h1 class="ai-title">Let&rsquo;s get you charged</h1>
        <div class="ai-hero-cards">
          <button type="button" class="ai-hero-card" data-ai-send="Book the nearest station">
            <i class="bi bi-lightning-charge-fill" aria-hidden="true"></i>
            <span>Book the nearest station</span>
          </button>
          <button type="button" class="ai-hero-card" data-ai-send="Find a DC fast charger">
            <i class="bi bi-ev-station-fill" aria-hidden="true"></i>
            <span>Find a DC fast charger</span>
          </button>
        </div>
      </div>

      <!-- Live region so a screen reader announces replies as they land. -->
      <div class="ai-thread" id="ai-thread" role="log" aria-live="polite" aria-label="Conversation"></div>

      <div class="ai-chips" id="ai-chips">
        <button type="button" class="ai-chip">Stations near me</button>
        <button type="button" class="ai-chip">My bookings</button>
        <button type="button" class="ai-chip">How much per kWh?</button>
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
        <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
        <p>Station details, prices and availability come live from STARQE. The assistant can still misread an unusual request, so review a booking before you confirm it.</p>
        <button type="button" aria-label="Dismiss notice">&times;</button>
      </div>

      <div class="ai-composer">
        <label for="ai-input" class="visually-hidden">Ask the assistant</label>
        <textarea id="ai-input" rows="1" placeholder="How can I help you charge?" autocomplete="off"></textarea>
        <button type="button" class="ai-send" id="ai-send" aria-label="Send message">
          <i class="bi bi-arrow-up" aria-hidden="true"></i>
        </button>
      </div>

      <p class="ai-foot">STARQE Assistant &middot; nothing is booked until you confirm it.</p>
    </div>
  </div>
</div>

<?php include 'includes/footer.php'; ?>
<script>
// The starter chips are plain markup so they render before JS runs;
// assistant.js rebinds them through the same send() path it uses for
// every other chip.
document.querySelectorAll('#ai-chips .ai-chip').forEach(function (b) {
  b.setAttribute('data-ai-send', b.textContent.trim());
});
</script>
<script src="<?= BASE_URL ?>/assets/js/assistant.js?v=<?= @filemtime(__DIR__.'/assets/js/assistant.js') ?: time() ?>"></script>
