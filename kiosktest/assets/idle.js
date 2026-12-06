// Kiosk idle reset. After IDLE_SECONDS without a touch, click, key or scroll, asks "Still there?".
// If nobody answers within WARN_SECONDS, the customer's cart is cleared and the kiosk returns to the
// Start screen (reset.php). Included on customer-facing kiosk pages only, never on the staff counter.
(() => {
    const IDLE_SECONDS = 90;
    const WARN_SECONDS = 20;
    const RESET_URL = '/cl-test/kiosktest/reset.php';

    let idleTimer = null;
    let countdownTimer = null;
    let secondsLeft = WARN_SECONDS;

    const style = document.createElement('style');
    style.textContent = `
        .kiosk-idle { position: fixed; inset: 0; z-index: 2000; display: flex; align-items: center; justify-content: center;
            padding: 1.5rem; background: rgb(41 33 30 / 62%); font-family: Inter, Manrope, Roboto, Arial, sans-serif; }
        .kiosk-idle[hidden] { display: none; }
        .kiosk-idle__box { width: min(26rem, 100%); padding: 2rem 1.75rem; border-radius: 1.25rem; background: #fff;
            color: #29211e; text-align: center; box-shadow: 0 1rem 3rem rgb(0 0 0 / 30%); }
        .kiosk-idle__box h2 { margin: 0 0 .5rem; font-size: 1.6rem; }
        .kiosk-idle__box p { margin: 0 0 1.5rem; color: #665a54; line-height: 1.45; }
        .kiosk-idle__count { display: block; margin-bottom: 1.25rem; color: #d92323; font-size: 3rem; font-weight: 800; line-height: 1; }
        .kiosk-idle__actions { display: grid; gap: .65rem; }
        .kiosk-idle__actions button { min-height: 3.25rem; border: 0; border-radius: 999px; font: inherit; font-weight: 700;
            font-size: 1.05rem; cursor: pointer; }
        .kiosk-idle__stay { background: #d92323; color: #fff; }
        .kiosk-idle__leave { background: #eee5e1; color: #5b4b45; }
        .kiosk-idle__actions button:focus-visible { outline: 3px solid #29211e; outline-offset: 3px; }
    `;
    document.head.appendChild(style);

    const overlay = document.createElement('div');
    overlay.className = 'kiosk-idle';
    overlay.hidden = true;
    overlay.setAttribute('role', 'alertdialog');
    overlay.setAttribute('aria-modal', 'true');
    overlay.setAttribute('aria-labelledby', 'kiosk-idle-title');
    overlay.setAttribute('aria-describedby', 'kiosk-idle-text');
    overlay.innerHTML = `
        <div class="kiosk-idle__box">
            <h2 id="kiosk-idle-title">Still there?</h2>
            <span class="kiosk-idle__count" id="kiosk-idle-count" aria-live="polite">${WARN_SECONDS}</span>
            <p id="kiosk-idle-text">Your order will be cleared and the kiosk will start over soon.</p>
            <div class="kiosk-idle__actions">
                <button type="button" class="kiosk-idle__stay" id="kiosk-idle-stay">I'm still here</button>
                <button type="button" class="kiosk-idle__leave" id="kiosk-idle-leave">Start over now</button>
            </div>
        </div>`;
    document.body.appendChild(overlay);

    const countEl = overlay.querySelector('#kiosk-idle-count');

    function resetKiosk() {
        window.location.href = RESET_URL;
    }

    function hideWarning() {
        clearInterval(countdownTimer);
        countdownTimer = null;
        overlay.hidden = true;
    }

    function showWarning() {
        secondsLeft = WARN_SECONDS;
        countEl.textContent = String(secondsLeft);
        overlay.hidden = false;
        overlay.querySelector('#kiosk-idle-stay').focus();
        countdownTimer = setInterval(() => {
            secondsLeft -= 1;
            countEl.textContent = String(Math.max(0, secondsLeft));
            if (secondsLeft <= 0) resetKiosk();
        }, 1000);
    }

    function restartIdleTimer() {
        if (!overlay.hidden) return; // While the warning is up, only its buttons count.
        clearTimeout(idleTimer);
        idleTimer = setTimeout(showWarning, IDLE_SECONDS * 1000);
    }

    overlay.querySelector('#kiosk-idle-stay').addEventListener('click', () => {
        hideWarning();
        restartIdleTimer();
    });
    overlay.querySelector('#kiosk-idle-leave').addEventListener('click', resetKiosk);

    ['pointerdown', 'keydown', 'wheel', 'touchstart', 'scroll'].forEach((type) => {
        window.addEventListener(type, restartIdleTimer, { passive: true, capture: true });
    });
    restartIdleTimer();
})();
