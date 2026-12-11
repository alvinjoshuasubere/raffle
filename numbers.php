<?php
require_once 'config.php';
if (!isset($current_event_id)) {
    $current_event_id = get_active_event_id($conn);
}

// ---- Settings for this module ----
if (isset($_POST['save_number_cfg'])) {
    $total_numbers = max(1, min(100000, intval($_POST['total_numbers'] ?? 100)));
    $min_number    = max(0, min(99999, intval($_POST['min_number'] ?? 1)));
    $total_numbers = min($total_numbers, 100000 - $min_number);
    $spin_secs     = max(1, min(60, intval($_POST['spin_seconds'] ?? 3)));
    $delay_secs    = max(0, min(120, intval($_POST['modal_delay_seconds'] ?? 0)));
    set_setting($conn, 'num_total_numbers',      (string)$total_numbers);
    set_setting($conn, 'num_min_number',         (string)$min_number);
    set_setting($conn, 'num_spin_seconds',       (string)$spin_secs);
    set_setting($conn, 'num_modal_delay_seconds', (string)$delay_secs);
    set_message('success', "Number generator updated: {$total_numbers} numbers.");
    header('Location: admin?page=numbers');
    exit;
}

$total_numbers = max(1, min(100000, intval(get_setting($conn, 'num_total_numbers', '100'))));
$min_number    = max(0, min(99999, intval(get_setting($conn, 'num_min_number', '1'))));
$total_numbers = min($total_numbers, 100000 - $min_number);
$spin_secs     = max(1, min(60, intval(get_setting($conn, 'num_spin_seconds', '3'))));
$delay_secs    = max(0, min(120, intval(get_setting($conn, 'num_modal_delay_seconds', '0'))));
$max_number    = $min_number + $total_numbers - 1;
?>
<?php display_message(); ?>

<div class="container1">
  <!-- SLOT MACHINE STAGE -->
  <div class="slot-hero">
    <div class="slot-machine" id="numMachine">

      <div class="slot-topper">
        <span class="star">&#9733;</span><span class="star">&#9733;</span><span class="star">&#9733;</span>
        <span class="topper-text">LUCKY DRAW</span>
        <span class="star">&#9733;</span><span class="star">&#9733;</span><span class="star">&#9733;</span>
      </div>

      <div class="slot-cabinet">
        <div class="slot-lights" id="numLights"></div>
        <div class="slot-window">
          <div class="slot-reels" id="numReels"><!-- digit reels injected by JS --></div>
          <div class="slot-shade"></div>
          <div class="slot-frame"></div>
        </div>
      </div>

      <div class="slot-plate">FIVE DIGIT LUCKY DRAW</div>
      <div class="spin-wrap">
        <button type="button" id="numSpinBtn" class="btn-spin-big">
          <span class="spin-text">DRAW NOW</span>
        </button>
      </div>
    </div>
  </div>

  <!-- CONTROL PANEL -->
  <div class="draw-panel">
    <div class="draw-panel-inner">

      <div class="draw-header-area">
        <div class="draw-header-icon">&#127919;</div>
        <div>
          <h2 class="draw-heading">Draw a Number</h2>
          <p class="draw-subtitle">Spin the reels to draw a random number</p>
        </div>
      </div>

      <div class="wheel-controls">
        <div class="num-current-range">
          Range: <strong><?php echo number_format($min_number); ?></strong> &ndash;
          <strong><?php echo number_format($max_number); ?></strong>
          &middot; <strong><?php echo number_format($total_numbers); ?></strong> tickets
        </div>



        <form method="POST" class="slot-timing" id="numCfgForm">
          <input type="hidden" name="save_number_cfg" value="1">
          <div class="slot-timing-title">Ticket Range</div>
          <div class="slot-timing-row">
            <label>Total Numbers
              <input type="number" name="total_numbers" min="1" max="100000" step="1"
                     value="<?php echo $total_numbers; ?>" required>
            </label>
            <label>Start At
              <input type="number" name="min_number" min="0" max="99999" step="1"
                     value="<?php echo $min_number; ?>" required>
            </label>
          </div>
          <div class="slot-timing-row">
            <label>Spin (sec)
              <input type="number" name="spin_seconds" min="1" max="60" step="1"
                     value="<?php echo $spin_secs; ?>" required>
            </label>
            <label>Countdown
              <input type="number" name="modal_delay_seconds" min="0" max="120" step="1"
                     value="<?php echo $delay_secs; ?>" required>
            </label>
          </div>
          <button type="submit" class="btn btn-primary slot-timing-save">Save</button>
          <div class="slot-timing-hint">Spin cannot be 0. Countdown 0 = show the number immediately.</div>
        </form>

        <div class="slot-countdown" id="numCountdown"></div>
      </div>

    </div>
  </div>
</div>

<!-- Full-page intense countdown overlay -->
<div class="page-count-overlay" id="numCountOverlay">
  <div class="pc-vignette"></div>
  <span class="pc-num" id="numCountNum"></span>
  <span class="pc-label">SHOWING NUMBER...</span>
</div>

<!-- WINNER MODAL (shows ONLY the number) -->
<div id="numWinnerModal" class="modal">
  <div class="modal-overlay"></div>
  <div class="modal-content num-winner-modal">
    <div class="num-winner-label">WINNING NUMBER</div>
    <div class="num-winner-value" id="numWinnerValue"></div>
    <div class="num-winner-sub" id="numWinnerSub"></div>
    <button type="button" class="btn btn-confirm num-ok" id="numWinnerClose">Close</button>
  </div>
</div>

<script>
(function () {
  const MIN = <?php echo $min_number; ?>;
  const TOTAL = <?php echo $total_numbers; ?>;
  const MAX = MIN + TOTAL - 1;
  const SPIN_MS = Math.max(500, <?php echo $spin_secs * 1000; ?> * 0.55); // faster slot spin
  const MODAL_DELAY_MS = <?php echo $delay_secs * 1000; ?>;
  const MAX_STRIP_CELLS = 800;   // hard cap on rendered cells (same as the wheel)
  const MIN_STRIP_CELLS = 400;   // never build a strip so short the roll looks stubby
  const STRIP_JITTER = 80;       // vary run length so back-to-back spins differ
  const FAST_PHASE = 0.82;
  const BOUNCE_MS = 240;
  const OVERSHOOT_PX = 22;
  const REEL_STOP_DELAY = 140;

  const reelsEl = document.getElementById('numReels');
  const spinBtn = document.getElementById('numSpinBtn');
  let spinning = false;

  // This edition has exactly five reels; configured numbers are kept within 00000–99999.
  const digitCount = 5;

  function el(id) { return document.getElementById(id); }

  function buildLights() {
    const c = el('numLights');
    if (!c || c.childElementCount > 0) return;
    for (let i = 0; i < 22; i++) {
      const d = document.createElement('div');
      d.className = 'slot-light-dot';
      d.style.animationDelay = ((i * 70) % 900) + 'ms';
      c.appendChild(d);
    }
  }

  // Build one vertical digit reel per digit of the winning number. Every reel
  // spins 0-9 and lands on the corresponding digit, so the machine reads as a
  // real 5-digit slot machine while still honoring the configured range.
  function buildReels(winner) {
    reelsEl.replaceChildren();
    if (TOTAL <= 0) return -1;

    const jitter = Math.floor(Math.random() * STRIP_JITTER);
    const cellCount = Math.min(MAX_STRIP_CELLS, Math.max(MIN_STRIP_CELLS, digitCount * 40)) - jitter;
    const landIndex = cellCount - 2;
    const winnerDigits = winner == null ? '' : String(winner).padStart(digitCount, '0');
    const columns = document.createDocumentFragment();

    for (let col = 0; col < digitCount; col++) {
      const column = document.createElement('div');
      column.className = 'slot-reel-column';
      const reelEl = document.createElement('div');
      reelEl.className = 'slot-reel';
      const cells = document.createDocumentFragment();

      for (let i = 0; i < cellCount; i++) {
        const digit = winner != null && i === landIndex
          ? winnerDigits[col]
          : String(Math.floor(Math.random() * 10));
        const cell = document.createElement('div');
        cell.className = 'slot-cell';
        cell.textContent = digit;
        if (i === landIndex) cell.dataset.land = '1';
        cells.appendChild(cell);
      }

      reelEl.appendChild(cells);
      column.appendChild(reelEl);
      columns.appendChild(column);
    }

    reelsEl.style.gridTemplateColumns = 'repeat(' + digitCount + ', minmax(0, 1fr))';
    reelsEl.appendChild(columns);
    return landIndex;
  }

  function cellHeight(reelEl) {
    const cell = reelEl.firstElementChild;
    return cell ? cell.offsetHeight : 120;
  }

  function resetReels() {
    reelsEl.querySelectorAll('.slot-reel').forEach(function (reelEl) {
      reelEl.style.transform = 'translate3d(0, -' + cellHeight(reelEl) + 'px, 0)';
    });
  }

  function spin() {
    if (spinning) return;
    if (TOTAL <= 0) return;
    spinning = true;
    spinBtn.disabled = true;
    spinBtn.classList.add('spinning');
    el('numLights').classList.add('lights-on');

    const winner = MIN + Math.floor(Math.random() * TOTAL);
    const landIndex = buildReels(winner);
    const reels = Array.from(reelsEl.querySelectorAll('.slot-reel'));
    reels.forEach(function (reelEl) { reelEl.style.transform = 'translate3d(0, 0, 0)'; });
    void reelsEl.offsetHeight;

    const reelTargets = reels.map(function (reelEl) {
      return { reel: reelEl, target: -(landIndex - 1) * cellHeight(reelEl) };
    });
    const start = performance.now();

    function frame(now) {
      const elapsed = now - start;
      const lastReelDoneAt = SPIN_MS + REEL_STOP_DELAY * (reelTargets.length - 1) + BOUNCE_MS;

      reelTargets.forEach(function (item, index) {
        const reelEl = item.reel;
        const target = item.target;
        const reelElapsed = elapsed - REEL_STOP_DELAY * index;
        const t = Math.max(0, Math.min(reelElapsed / SPIN_MS, 1));
        let eased;
        if (t < FAST_PHASE) {
          eased = (t / FAST_PHASE) * 0.90;
        } else {
          const u = (t - FAST_PHASE) / (1 - FAST_PHASE);
          eased = 0.90 + (1 - Math.pow(1 - u, 2)) * 0.10;
        }

        const bounceProgress = (reelElapsed - SPIN_MS) / BOUNCE_MS;
        const extra = bounceProgress >= 0 && bounceProgress <= 1
          ? -OVERSHOOT_PX * Math.exp(-4.5 * bounceProgress) * Math.cos(10 * bounceProgress)
          : 0;

        reelEl.style.transform = 'translate3d(0, ' + (target * eased + extra) + 'px, 0)';
        reelEl.classList.toggle('fast', reelElapsed >= 0 && reelElapsed < SPIN_MS * FAST_PHASE);
      });

      if (elapsed < lastReelDoneAt) {
        requestAnimationFrame(frame);
      } else {
        spinning = false;
        spinBtn.disabled = false;
        spinBtn.classList.remove('spinning');
        reels.forEach(function (reelEl) { reelEl.classList.remove('fast'); });
        reelsEl.querySelectorAll('[data-land]').forEach(function (cell) { cell.classList.add('is-winner'); });
        showCountdown(winner);
      }
    }
    requestAnimationFrame(frame);
  }

  function showCountdown(winner) {
    if (MODAL_DELAY_MS > 0) {
      const ovEl = el('numCountOverlay');
      const numEl = el('numCountNum');
      let remaining = Math.round(MODAL_DELAY_MS / 1000);
      const total = remaining;
      ovEl.classList.remove('mid', 'final');
      numEl.textContent = remaining;
      ovEl.classList.add('show');
      numEl.classList.remove('tick'); void numEl.offsetWidth; numEl.classList.add('tick');
      const tick = setInterval(function () {
        remaining--;
        if (remaining > 0) {
          if (remaining <= Math.ceil(total / 2)) ovEl.classList.add('mid');
          numEl.textContent = remaining;
          numEl.classList.remove('tick'); void numEl.offsetWidth; numEl.classList.add('tick');
        } else {
          clearInterval(tick);
          ovEl.classList.add('final');
          numEl.textContent = '';
          setTimeout(function () {
            ovEl.classList.remove('show', 'mid', 'final');
            showWinner(winner);
          }, 650);
        }
      }, 1000);
    } else {
      showWinner(winner);
    }
  }

  function showWinner(num) {
    document.getElementById('numWinnerValue').textContent = String(num).padStart(digitCount, '0');
    document.getElementById('numWinnerSub').textContent = 'Ticket # ' + num + ' of ' + MAX;
    document.getElementById('numWinnerModal').classList.add('show');
    if (typeof startConfetti === 'function') startConfetti();
  }

  spinBtn.addEventListener('click', spin);
  document.getElementById('numWinnerClose').addEventListener('click', function () {
    document.getElementById('numWinnerModal').classList.remove('show');
    if (typeof stopConfetti === 'function') stopConfetti();
  });
  document.getElementById('numWinnerModal').addEventListener('click', function (e) {
    if (e.target === this) {
      this.classList.remove('show');
      if (typeof stopConfetti === 'function') stopConfetti();
    }
  });

  buildLights();
  buildReels(null);
  resetReels();
})();
</script>

<style>
  .num-current-range {
    text-align: center;
    font-size: 14px;
    color: #64748b;
    line-height: 1.6;
    font-weight: 600;
    margin-bottom: 22px;
  }
  .num-current-range strong { color: #1e293b; font-weight: 800; }

  /* Winner modal - number only */
  .num-winner-modal { text-align: center; }
  .num-winner-label {
    font-size: 13px; font-weight: 800; letter-spacing: 4px;
    text-transform: uppercase; color: #f9a8d4; margin-bottom: 12px;
  }
  .num-winner-value {
    font-size: clamp(70px, 14vw, 150px); font-weight: 900; line-height: 1.05;
    color: #ffffff; font-variant-numeric: tabular-nums;
    letter-spacing: 2px; margin: 10px 0 6px;
    text-shadow:
      0 8px 30px rgba(0, 0, 0, 0.35),
      0 0 50px rgba(236, 73, 153, 0.55);
  }
  .num-winner-sub {
    font-size: 15px; color: #cbd5e1; margin-bottom: 30px;
    letter-spacing: 0.4px;
  }
  .num-ok {
    min-width: 180px;
    background: linear-gradient(135deg, #ec4899, #f472b6) !important;
    border: none !important;
    color: #fff !important;
    border-radius: 12px !important;
    font-weight: 800;
    letter-spacing: 1px;
  }
  .num-ok:hover { filter: brightness(1.07); }
</style>
<style>

/* Five-digit pink arcade raffle machine: Numbers page only. */
body.num-active .container1 {
  background: radial-gradient(ellipse at 25% 25%,#ffb2d3 0%,#f471a5 36%,#d43b7b 75%,#8c1b56 100%);
}
body.num-active .container1::before {
  opacity:.12;
}
body.num-active .slot-hero {
  z-index:2;
  padding:clamp(12px,2vw,30px);
}
body.num-active #numMachine {
  --cell-h:clamp(80px,10.5vw,116px);
  width:min(680px,100%);
  padding:clamp(18px,2.7vw,32px);
  border:5px solid #ffb9d5;
  border-radius:42px 42px 56px 56px;
  background:linear-gradient(155deg,#ffe1ee 0%,#ff9fc6 14%,#fd6faa 48%,#e83883 79%,#bd1c62 100%);
  box-shadow:0 27px 0 #9e1857,0 39px 60px #7b134883,inset 0 7px 8px #fff9,inset 0 -7px 14px #9d205f55;
  backdrop-filter:none;
  -webkit-backdrop-filter:none;
  text-align:center;
}
body.num-active #numMachine::before {
  inset:9px;
  border:2px solid #ffe4a5;
  border-radius:32px 32px 46px 46px;
  box-shadow:inset 0 0 20px #fff7;
}
body.num-active #numMachine .slot-topper {
  margin:0 0 20px;
  gap:clamp(4px,.7vw,12px);
}
body.num-active #numMachine .topper-text {
  color:#8c164b;
  letter-spacing:.1em;
  font-size:clamp(21px,3.1vw,36px);
  text-shadow:0 2px #fff7;
}
body.num-active #numMachine .star {
  color:#ffe765;
  text-shadow:0 2px 4px #b32d65;
}
body.num-active #numMachine .slot-cabinet {
  padding:clamp(10px,1.8vw,18px);
  border:7px solid #c9226e;
  border-radius:25px;
  background:linear-gradient(160deg,#fa72a5,#d32671 75%,#8b1045);
  box-shadow:inset 0 3px 9px #fff9,0 10px 18px #90094f66,0 0 0 3px #ffdb8c;
  backdrop-filter:none;
  -webkit-backdrop-filter:none;
}
body.num-active #numMachine .slot-window {
  border-radius:17px;
  border:5px solid #8e0c45;
  background:#a51450;
  box-shadow:inset 0 0 22px #6f083acc,0 3px 4px #fff7;
}
body.num-active #numMachine .slot-reels {
  column-gap:clamp(3px,.8vw,10px);
}
body.num-active #numMachine .slot-reel-column {
  border:2px solid #f7c0d3;
  border-radius:10px;
  background:linear-gradient(90deg,#ffc4db,#fff7f8 18%,#fff 75%,#ecb4c8);
  box-shadow:inset 0 0 13px #a8327655,0 1px 6px #590e3655;
  backdrop-filter:none;
  -webkit-backdrop-filter:none;
}
body.num-active #numMachine .slot-cell {
  margin:0 1px;
  border:0;
  border-bottom:1px solid #f4afc9;
  border-radius:0;
  background:linear-gradient(180deg,#f8ccd9,#fffafa 25%,#fff 65%,#ffcade);
  box-shadow:none;
  color:#dc145e;
  font-size:clamp(29px,5vw,62px);
  font-weight:900;
  text-shadow:0 2px 1px #fff;
}
body.num-active #numMachine .slot-cell.is-winner {
  background:linear-gradient(180deg,#fff1bc,#fff,#ffe5f1);
  color:#b70a4d;
}
body.num-active #numMachine .slot-plate {
  margin:22px auto 12px;
  color:#fff9d0;
  text-shadow:0 2px 4px #9d164d;
  letter-spacing:.2em;
  font-size:12px;
}
body.num-active #numMachine .spin-wrap {
  width:min(440px,93%);
  margin:12px auto 4px;
  padding:6px;
  border:5px solid #ffb61e;
  border-radius:28px;
  background:linear-gradient(#ffeeb0,#fa8e05);
  box-shadow:0 9px 0 #aa2757,0 16px 22px #8c174f66,inset 0 2px 4px #fff9;
  transition:transform .18s ease,box-shadow .18s ease;
}
body.num-active #numMachine .spin-wrap::before {display:none}
body.num-active #numMachine .btn-spin-big {
  display:flex;
  justify-content:center;
  align-items:center;
  width:100%;
  min-height:clamp(72px,11vh,105px);
  margin:0;
  padding:12px;
  border:0;
  border-radius:19px;
  background:linear-gradient(180deg,#fff9ad 0%,#ffec35 36%,#ffcc00 71%,#ff9a00 100%);
  color:#ab2451;
  font-size:clamp(26px,4vw,45px);
  font-weight:900;
  letter-spacing:.03em;
  text-shadow:0 2px #fff9;
  box-shadow:inset 0 8px 9px #fff9,inset 0 -5px 7px #e78200;
  cursor:pointer;
}
body.num-active #numMachine .btn-spin-big::after {display:none}
body.num-active #numMachine .btn-spin-big:hover:not(:disabled) {filter:brightness(1.07)}
body.num-active #numMachine .btn-spin-big:focus-visible {outline:4px solid #79114d;outline-offset:5px}
body.num-active #numMachine .btn-spin-big:disabled {opacity:.72;cursor:wait}
body.num-active #numMachine .spin-wrap:has(.btn-spin-big:active:not(:disabled)) {transform:translateY(5px);box-shadow:0 4px 0 #aa2757,0 10px 15px #8c174f66}
body.num-active .draw-panel {background:#fff3f9f2;border-left:1px solid #f6bad4}
body.num-active .draw-heading {color:#982552}
body.num-active .num-current-range strong {color:#a01d56}
body.num-active .slot-timing-save,.num-ok {background:linear-gradient(135deg,#f9a9cf,#e73f88)}
@media(max-width:1100px) {
  body.num-active .slot-hero {padding:22px 12px}
  body.num-active #numMachine {width:min(620px,94vw)}
}
@media(max-width:640px) {
  body.num-active #numMachine {--cell-h:72px;padding:14px 11px 19px;border-width:3px;border-radius:27px}
  body.num-active #numMachine::before {inset:5px;border-radius:22px}
  body.num-active #numMachine .slot-cabinet {padding:7px;border-width:4px;border-radius:15px}
  body.num-active #numMachine .slot-window {border-width:3px;border-radius:10px}
  body.num-active #numMachine .slot-reels {column-gap:3px}
  body.num-active #numMachine .slot-reel-column {border-width:1px;border-radius:5px}
  body.num-active #numMachine .slot-cell {font-size:30px}
  body.num-active #numMachine .slot-topper {margin-bottom:12px}
  body.num-active #numMachine .slot-plate {font-size:10px;letter-spacing:.1em;margin:13px 0}
  body.num-active #numMachine .spin-wrap {border-width:3px;border-radius:19px}
  body.num-active #numMachine .btn-spin-big {min-height:67px;border-radius:14px}
}
</style>
