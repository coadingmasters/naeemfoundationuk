// Naeem Foundation — front-end interactions

import intlTelInput from 'intl-tel-input';
import 'intl-tel-input/styles';

document.addEventListener('DOMContentLoaded', () => {
    // Active region (set as data-* on <body> by the layout).
    window.NF_CURRENCY = document.body.dataset.currency || '£';
    window.NF_REGION = document.body.dataset.region || 'gb';

    setupPhoneInputs();
    setupRegionSwitch();
    setupZakatCalc();
    setupMobileMenu();
    setupSubnav();
    setupTabs();
    setupReveal();
    setupChoiceGroups();
    setupShopBag();
    setupQtyStepper();
    setupCustomSelects();
    setupPaymentForm();
    setupPayPal();
    setupRamadanScheduler();
    setupFridayScheduler();
    setupPrintButtons();
    setupHeader();
    setupOrgField();
    setupCoverFee();
    setupCookieConsent();
    setupVideoCards();
    setupAddonsModal();
    setupQuickbar();
    setupWholeNumberInputs();
    setupDonatePanel();
    setupAddressLookup();
    setupAjaxPagination();
    setupCart();
    setupScrollTop();
    setupSlideCarousel(document.querySelector('[data-carousel="hero"]'), 5000);
    setupSlideCarousel(document.querySelector('[data-carousel="appeals"]'));
    setupTrackCarousel(document.querySelector('[data-carousel="causes"]'));
});

/* ---------- International phone inputs (flags + dial code) ---------- */
function setupPhoneInputs() {
    const inputs = document.querySelectorAll('input[type="tel"][name="phone"]');
    if (!inputs.length) return;

    const initialCountry = (window.NF_REGION || 'gb').toLowerCase();

    inputs.forEach((input) => {
        const iti = intlTelInput(input, {
            initialCountry,
            separateDialCode: true,
            countrySearch: true,
            // Append the country dropdown to <body> so it isn't clipped or stacked
            // under other form fields (textarea/buttons).
            dropdownParent: document.body,
        });

        // Keep the wrapper full-width so it matches the form field.
        const wrap = input.closest('.iti');
        if (wrap) wrap.style.width = '100%';

        // Prepend the selected dial code on submit so the backend gets the full number.
        const form = input.closest('form');
        if (form) {
            form.addEventListener('submit', () => {
                const val = input.value.trim();
                if (val && !val.startsWith('+')) {
                    const cc = iti.getSelectedCountryData().dialCode;
                    if (cc) input.value = '+' + cc + ' ' + val;
                }
            });
        }
    });
}

/* ---------- Zakat calculator (live 2.5% of net zakatable wealth) ---------- */
function setupZakatCalc() {
    const root = document.querySelector('[data-zakat-calc]');
    if (!root) return;

    const sym = window.NF_CURRENCY || '£';
    const fmt = (n) => sym + (Number(n) || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const val = (el) => { const v = parseFloat(el.value); return isFinite(v) && v > 0 ? v : 0; };
    const sum = (sel) => Array.from(root.querySelectorAll(sel)).reduce((s, el) => s + val(el), 0);

    const nisabEl = root.querySelector('[data-zakat-nisab]');
    const out = {
        total: root.querySelector('[data-zakat-total]'),
        liab: root.querySelector('[data-zakat-liab]'),
        net: root.querySelector('[data-zakat-net]'),
        status: root.querySelector('[data-zakat-status]'),
        due: root.querySelector('[data-zakat-due]'),
    };
    const amountInput = root.querySelector('[data-zakat-amount-input]');
    const giveBtn = root.querySelector('[data-zakat-give-btn]');
    const giveLabel = root.querySelector('[data-zakat-give-label]');

    const recalc = () => {
        const assets = sum('[data-zakat]');
        const liabilities = sum('[data-zakat-liability]');
        const net = Math.max(0, assets - liabilities);
        const nisab = nisabEl ? val(nisabEl) : 0;
        const above = net > 0 && net >= nisab;
        const due = above ? net * 0.025 : 0;

        if (out.total) out.total.textContent = fmt(assets);
        if (out.liab) out.liab.textContent = '−' + fmt(liabilities);
        if (out.net) out.net.textContent = fmt(net);
        if (out.due) out.due.textContent = fmt(due);
        if (out.status) {
            out.status.textContent = net <= 0
                ? 'Enter your assets to begin'
                : (above ? 'Above nisab — Zakat is due' : 'Below nisab — no Zakat due');
            out.status.classList.toggle('is-due', above);
        }
        if (amountInput) amountInput.value = due.toFixed(2);
        if (giveLabel) giveLabel.textContent = fmt(due);
        if (giveBtn) giveBtn.disabled = due < 1;
    };

    root.querySelectorAll('input[type=number]').forEach((el) => el.addEventListener('input', recalc));
    recalc();
}

/* ---------- Header region / currency switcher ---------- */
function setupRegionSwitch() {
    const root = document.querySelector('[data-region-switch]');
    if (!root) return;
    const btn = root.querySelector('[data-region-toggle]');
    const menu = root.querySelector('[data-region-menu]');
    if (!btn || !menu) return;

    // Move the menu to <body> so the top bar's overflow:hidden + backdrop-filter
    // (which contains fixed descendants) can't clip it.
    document.body.appendChild(menu);

    // Fixed-position the menu under the button.
    const place = () => {
        const r = btn.getBoundingClientRect();
        menu.style.top = (r.bottom + 8) + 'px';
        menu.style.right = Math.max(8, window.innerWidth - r.right) + 'px';
    };
    const open = () => { place(); menu.hidden = false; requestAnimationFrame(() => menu.classList.add('is-open')); btn.setAttribute('aria-expanded', 'true'); };
    const close = () => { menu.classList.remove('is-open'); btn.setAttribute('aria-expanded', 'false'); setTimeout(() => { menu.hidden = true; }, 180); };

    btn.addEventListener('click', (e) => { e.stopPropagation(); menu.hidden ? open() : close(); });
    document.addEventListener('click', (e) => { if (!menu.hidden && !menu.contains(e.target) && !btn.contains(e.target)) close(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !menu.hidden) close(); });
    window.addEventListener('resize', () => { if (!menu.hidden) place(); });
    window.addEventListener('scroll', () => { if (!menu.hidden) place(); }, { passive: true });
}

/* ---------- Custom brand-styled dropdowns (Quick Donate) ---------- */
function setupCustomSelects() {
    const roots = [...document.querySelectorAll('[data-cselect]')];
    if (!roots.length) return;

    const closeAll = (except) => {
        roots.forEach((el) => {
            if (el !== except) {
                el.classList.remove('is-open');
                const b = el.querySelector('[data-cselect-btn]');
                if (b) b.setAttribute('aria-expanded', 'false');
            }
        });
    };

    roots.forEach((root) => {
        const btn = root.querySelector('[data-cselect-btn]');
        const label = root.querySelector('[data-cselect-label]');
        const input = root.querySelector('[data-cselect-input]');
        const opts = [...root.querySelectorAll('.nf-cselect__opt')];
        if (!btn || !label) return;

        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const isOpen = root.classList.contains('is-open');
            closeAll(root);
            root.classList.toggle('is-open', !isOpen);
            btn.setAttribute('aria-expanded', String(!isOpen));
        });

        opts.forEach((opt) => {
            opt.addEventListener('click', () => {
                opts.forEach((o) => o.classList.remove('is-selected'));
                opt.classList.add('is-selected');
                label.textContent = opt.textContent.trim();
                btn.classList.remove('nf-cselect__btn--placeholder');
                if (input) input.value = opt.getAttribute('data-value') || opt.textContent.trim();
                root.classList.remove('is-open');
                btn.setAttribute('aria-expanded', 'false');
            });
        });
    });

    document.addEventListener('click', () => closeAll());
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeAll();
    });
}

/* ---------- Payment form: card formatting, digit guards, submit state ---------- */
function setupPaymentForm() {
    const form = document.querySelector('[data-payment-form]');
    if (!form) return;

    // Group the card number into blocks of four as the donor types.
    const cardNumber = form.querySelector('[data-card-number]');
    if (cardNumber) {
        cardNumber.addEventListener('input', () => {
            const digits = cardNumber.value.replace(/\D/g, '').slice(0, 19);
            cardNumber.value = digits.replace(/(\d{4})(?=\d)/g, '$1 ');
        });
    }

    // CVC is digits only.
    const cvc = form.querySelector('[data-cvc]');
    if (cvc) {
        cvc.addEventListener('input', () => {
            cvc.value = cvc.value.replace(/\D/g, '').slice(0, 4);
        });
    }

    // Prevent double submits and show progress.
    form.addEventListener('submit', () => {
        const btn = form.querySelector('[data-payment-submit]');
        const spinner = form.querySelector('[data-payment-spinner]');
        const label = form.querySelector('[data-payment-label]');
        if (!btn) return;

        btn.disabled = true;
        spinner?.classList.remove('hidden');
        if (label) label.textContent = 'Processing…';
    });
}

/* ---------- Ramadan giving scheduler ---------- */
function setupRamadanScheduler() {
    const root = document.querySelector('[data-ramadan]');
    if (!root) return;

    let nights = Number(root.dataset.nights) || 30;

    const amountBtns = [...root.querySelectorAll('[data-rg-amount]')];
    const boostBtns = [...root.querySelectorAll('[data-rg-boost]')];
    const causeBtns = [...root.querySelectorAll('[data-rg-cause]')];
    const durationBtns = [...root.querySelectorAll('[data-rg-duration]')];
    const freqBtns = [...root.querySelectorAll('[data-rg-freq]')];
    const custom = root.querySelector('[data-rg-custom]');
    const totalEl = root.querySelector('[data-rg-total]');
    const totalLabelEl = root.querySelector('[data-rg-total-label]');
    const boostEl = root.querySelector('[data-rg-boost-amount]');
    const boostWrap = root.querySelector('[data-rg-boost-wrap]');
    const recurNoteEl = root.querySelector('[data-rg-recur-note]');
    const freqHintEl = root.querySelector('[data-rg-freq-hint]');
    const amountInput = root.querySelector('[data-rg-amount-input]');
    const frequencyInput = root.querySelector('[data-rg-frequency-input]');
    const causeInput = root.querySelector('[data-rg-cause-input]');
    const scheduleInput = root.querySelector('[data-rg-schedule-input]');
    const nightsCountEl = root.querySelector('[data-rg-nights-count]');
    const rangeEl = root.querySelector('p[data-rg-range]');
    const submit = root.querySelector('[data-rg-submit]');

    let daily = Number(custom?.value) || 0;
    let boost = 0;
    let freq = 'one-off';
    let cause = causeBtns.find((b) => b.classList.contains('is-selected'))?.dataset.rgCause ?? '';

    const money = (n) => `${window.NF_CURRENCY || '£'}${n.toFixed(2)}`;

    // Re-reads a duration button's nights/range for the current freq mode —
    // "Odd Nights" covers 5 nights one-off but 9 (21st-29th) once recurring,
    // since a daily auto-charge can't skip specific dates (see the button's
    // data-rg-recur-* attributes, set server-side in the blade).
    const applyDuration = (btn) => {
        const n = freq === 'one-off' ? btn.dataset.rgNights : (btn.dataset.rgRecurNights || btn.dataset.rgNights);
        const range = freq === 'one-off' ? btn.dataset.rgRange : (btn.dataset.rgRecurRange || btn.dataset.rgRange);
        nights = Number(n);
        if (rangeEl && range) rangeEl.textContent = range;
    };

    const render = () => {
        const extra = freq === 'one-off' ? daily * (boost / 100) : 0;
        const total = freq === 'one-off' ? daily * nights + extra : daily;

        if (boostEl) boostEl.textContent = money(extra);
        if (totalEl) totalEl.textContent = money(total);
        if (totalLabelEl) totalLabelEl.textContent = freq === 'one-off' ? 'Total' : 'Per day';
        if (recurNoteEl) recurNoteEl.classList.toggle('hidden', freq === 'one-off');
        if (amountInput) amountInput.value = total.toFixed(2);
        if (frequencyInput) frequencyInput.value = freq;
        // A daily gift is a dated schedule (30 days / last 10 / odd nights / remaining); the server works out the dates.
        const activeDuration = durationBtns.find((b) => b.classList.contains('is-selected'));
        if (scheduleInput) scheduleInput.value = freq === 'one-off' || !activeDuration ? '' : `ramadan:${activeDuration.dataset.rgDuration}`;
        if (causeInput) {
            causeInput.value = freq === 'one-off'
                ? `${cause} (Ramadan ${nights} Nights)`
                : `${cause} (Ramadan Daily Giving)`;
        }
        if (submit) submit.disabled = !(total > 0);
        if (nightsCountEl) nightsCountEl.textContent = nights;

        // Highlight the preset matching the current daily amount (if any).
        amountBtns.forEach((b) => b.classList.toggle('is-selected', Number(b.dataset.rgAmount) === daily));
    };

    durationBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            durationBtns.forEach((b) => b.classList.toggle('is-selected', b === btn));
            applyDuration(btn);
            render();
        });
    });

    freqBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            freq = btn.dataset.rgFreq;
            freqBtns.forEach((b) => b.classList.toggle('is-selected', b === btn));

            if (boostWrap) boostWrap.classList.toggle('hidden', freq !== 'one-off');
            if (freq !== 'one-off') {
                boost = 0;
                boostBtns.forEach((b) => b.classList.toggle('is-selected', Number(b.dataset.rgBoost) === 0));
            }
            if (freqHintEl) {
                freqHintEl.textContent = freq === 'one-off'
                    ? 'Charged once as a single payment covering the whole schedule.'
                    : 'Charged automatically every day — cancel any time.';
            }

            const activeDuration = durationBtns.find((b) => b.classList.contains('is-selected'));
            if (activeDuration) applyDuration(activeDuration);

            render();
        });
    });

    amountBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            daily = Number(btn.dataset.rgAmount);
            if (custom) custom.value = daily;
            render();
        });
    });

    custom?.addEventListener('input', () => {
        daily = Math.max(0, Number(custom.value) || 0);
        render();
    });

    boostBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            boost = Number(btn.dataset.rgBoost);
            boostBtns.forEach((b) => b.classList.toggle('is-selected', b === btn));
            render();
        });
    });

    causeBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            cause = btn.dataset.rgCause;
            causeBtns.forEach((b) => b.classList.toggle('is-selected', b === btn));
            render();
        });
    });

    render();
}

/* ---------- Friday giving scheduler ---------- */
function setupFridayScheduler() {
    const root = document.querySelector('[data-friday]');
    if (!root) return;

    const amountBtns = [...root.querySelectorAll('[data-fg-amount]')];
    const causeBtns = [...root.querySelectorAll('[data-fg-cause]')];
    const freqBtns = [...root.querySelectorAll('[data-fg-freq]')];
    const custom = root.querySelector('[data-fg-custom]');
    const totalEl = root.querySelector('[data-fg-total]');
    const totalLabelEl = root.querySelector('[data-fg-total-label]');
    const recurNoteEl = root.querySelector('[data-fg-recur-note]');
    const freqHintEl = root.querySelector('[data-fg-freq-hint]');
    const amountInput = root.querySelector('[data-fg-amount-input]');
    const frequencyInput = root.querySelector('[data-fg-frequency-input]');
    const causeInput = root.querySelector('[data-fg-cause-input]');
    const submit = root.querySelector('[data-fg-submit]');

    // Wording differs between the Friday and monthly versions of the page.
    const labels = {
        oneOff: root.dataset.fgOneoffLabel || 'Friday Giving',
        recur: root.dataset.fgRecurLabel || 'Every Friday',
        per: root.dataset.fgPer || 'Per Friday',
        hint: root.dataset.fgHint || 'Charged automatically every Friday — cancel any time.',
    };

    let amount = Number(custom?.value) || 0;
    let freq = 'one-off';
    let cause = causeBtns.find((b) => b.classList.contains('is-selected'))?.dataset.fgCause ?? '';

    const money = (n) => `${window.NF_CURRENCY || '£'}${n.toFixed(2)}`;

    const render = () => {
        if (totalEl) totalEl.textContent = money(amount);
        if (totalLabelEl) totalLabelEl.textContent = freq === 'one-off' ? 'Total' : labels.per;
        if (recurNoteEl) recurNoteEl.classList.toggle('hidden', freq === 'one-off');
        if (amountInput) amountInput.value = amount.toFixed(2);
        if (frequencyInput) frequencyInput.value = freq;
        if (causeInput) {
            causeInput.value = freq === 'one-off'
                ? `${cause} (${labels.oneOff})`
                : `${cause} (${labels.recur})`;
        }
        if (submit) submit.disabled = !(amount > 0);

        amountBtns.forEach((b) => b.classList.toggle('is-selected', Number(b.dataset.fgAmount) === amount));
    };

    freqBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            freq = btn.dataset.fgFreq;
            freqBtns.forEach((b) => b.classList.toggle('is-selected', b === btn));
            if (freqHintEl) {
                freqHintEl.textContent = freq === 'one-off'
                    ? 'Charged once as a single payment.'
                    : labels.hint;
            }
            render();
        });
    });

    amountBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            amount = Number(btn.dataset.fgAmount);
            if (custom) custom.value = amount;
            render();
        });
    });

    custom?.addEventListener('input', () => {
        amount = Math.max(0, Number(custom.value) || 0);
        render();
    });

    causeBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            cause = btn.dataset.fgCause;
            causeBtns.forEach((b) => b.classList.toggle('is-selected', b === btn));
            render();
        });
    });

    render();
}

/* ---------- Header: transparent over hero → solid on scroll ---------- */
function setupHeader() {
    const header = document.querySelector('[data-header]');
    if (!header) return;

    // Publish the live header height so the drawer, its backdrop and the mobile
    // basket sheet can sit flush beneath it. It changes when the top bar
    // collapses on scroll, so track it rather than hard-coding a value.
    const publishHeight = () => {
        document.documentElement.style.setProperty('--nf-header-h', `${header.offsetHeight}px`);
    };
    publishHeight();
    if (window.ResizeObserver) new ResizeObserver(publishHeight).observe(header);
    window.addEventListener('resize', publishHeight, { passive: true });

    // Overlay headers only: they're fixed, so collapsing the top bar costs no
    // reflow. A solid header is sticky and still occupies flow — shrinking it
    // mid-scroll would jerk the page content up by the bar's height.
    if (!header.classList.contains('nf-header--overlay')) return;

    let ticking = false;
    const update = () => {
        header.classList.toggle('is-scrolled', window.scrollY > 40);
        ticking = false;
    };

    window.addEventListener('scroll', () => {
        if (!ticking) {
            window.requestAnimationFrame(update);
            ticking = true;
        }
    }, { passive: true });

    update();
}

/* ---------- Checkout: reveal organisation name when donating on behalf of one ---------- */
function setupOrgField() {
    const toggle = document.querySelector('[data-org-toggle]');
    const field = document.querySelector('[data-org-field]');
    if (!toggle || !field) return;

    const input = field.querySelector('input');

    const sync = () => {
        field.classList.toggle('hidden', !toggle.checked);
        if (input) input.required = toggle.checked;
    };

    toggle.addEventListener('change', sync);
    sync();
}

/* ---------- Payment: live total as the fee-cover box is toggled ---------- */
function setupCoverFee() {
    const summary = document.querySelector('[data-summary]');
    const checkbox = document.querySelector('[data-cover-fee]');
    if (!summary || !checkbox) return;

    const feeLine = summary.querySelector('[data-fee-line]');
    const totalLine = summary.querySelector('[data-total-line]');
    const subtotal = parseFloat(summary.dataset.subtotal) || 0;
    const fee = parseFloat(summary.dataset.fee) || 0;

    const money = (n) => `${window.NF_CURRENCY || '£'}${n.toFixed(2)}`;

    const update = () => {
        const covered = checkbox.checked;
        if (feeLine) feeLine.textContent = money(covered ? fee : 0);
        if (totalLine) totalLine.textContent = money(subtotal + (covered ? fee : 0));
    };

    checkbox.addEventListener('change', update);
    update();
}

/* ---------- PayPal Smart Buttons ----------
 * Drives both the donation basket and the shop checkout. The browser never
 * sends an amount — the server recalculates the total from the live basket on
 * both the create and the capture call.
 */
function setupPayPal() {
    const root = document.querySelector('[data-paypal]');
    if (!root) return;

    // The SDK is a plain <script> in the page's script stack. If it hasn't
    // finished loading yet, come back when it has.
    if (!window.paypal) {
        const sdk = document.querySelector('[data-nf-paypal-sdk]');
        if (sdk) sdk.addEventListener('load', setupPayPal, { once: true });
        return;
    }

    const buttons = root.querySelector('[data-paypal-buttons]');
    const errorBox = root.querySelector('[data-paypal-error]');
    const busy = root.querySelector('[data-paypal-busy]');
    if (!buttons) return;

    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const { orderUrl, captureUrl, form: formSelector, paypalMode } = root.dataset;
    const isSubscription = paypalMode === 'subscription';

    const showError = (message) => {
        if (!errorBox) return;
        errorBox.textContent = message;
        errorBox.hidden = false;
        // Restart the shake so a repeated error still registers visually.
        errorBox.style.animation = 'none';
        void errorBox.offsetWidth;
        errorBox.style.animation = '';
        errorBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };

    const clearError = () => {
        if (!errorBox) return;
        errorBox.hidden = true;
        errorBox.textContent = '';
    };

    const setBusy = (on) => {
        if (busy) busy.hidden = !on;
    };

    const post = async (url, payload) => {
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'application/json',
            },
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        });

        const data = await res.json().catch(() => ({}));

        if (!res.ok) {
            throw new Error(data.error || 'Something went wrong. Please try again.');
        }

        return data;
    };

    // Build the payload our create endpoint needs (fee choice + any details form).
    const buildPayload = () => {
        const payload = {};

        const coverFee = document.querySelector('[data-cover-fee]');
        if (coverFee) payload.cover_fee = coverFee.checked ? 1 : 0;

        // One subscription per regular gift: say which gift this button is for.
        if (root.dataset.line) payload.line = root.dataset.line;

        if (formSelector) {
            const form = document.querySelector(formSelector);
            if (form && !form.reportValidity()) {
                throw new Error('Please complete your delivery details first.');
            }
            if (form) {
                new FormData(form).forEach((value, key) => {
                    if (key !== '_token') payload[key] = value;
                });
            }
        }

        return payload;
    };

    const finish = async (finalPayload) => {
        setBusy(true);
        buttons.style.pointerEvents = 'none';
        try {
            const res = await post(captureUrl, finalPayload);
            window.location.href = res.redirect;
        } catch (e) {
            setBusy(false);
            buttons.style.pointerEvents = '';
            showError(e.message);
        }
    };

    const config = {
        style: {
            layout: 'vertical',
            color: 'gold', // PayPal's most recognisable, best-converting button
            shape: 'pill',
            label: isSubscription ? 'subscribe' : 'paypal',
            height: 48,
            tagline: false, // we show our own trust row instead
        },
        onCancel: () => clearError(),
        onError: () => showError('PayPal could not be reached. Please try again in a moment.'),
    };

    if (isSubscription) {
        // Monthly: create (or reuse) a plan server-side, then start a subscription.
        config.createSubscription = async (data, actions) => {
            clearError();
            let plan;
            try {
                plan = await post(orderUrl, buildPayload());
            } catch (e) {
                showError(e.message);
                throw e;
            }
            // A Ramadan / Dhul Hijjah gift that starts on a later night carries its start time.
            return actions.subscription.create({
                plan_id: plan.plan_id,
                custom_id: plan.reference,
                ...(plan.start_time ? { start_time: plan.start_time } : {}),
            });
        };
        config.onApprove = (data) => finish({ subscription_id: data.subscriptionID, line: root.dataset.line });
    } else {
        // One-off: create an order, then capture it.
        config.createOrder = async () => {
            clearError();
            try {
                const data = await post(orderUrl, buildPayload());
                return data.id;
            } catch (e) {
                showError(e.message);
                throw e;
            }
        };
        config.onApprove = (data) => finish({ order_id: data.orderID });
    }

    window.paypal
        .Buttons(config)
        .render(buttons)
        // Drop the shimmer and fade the real buttons in.
        .then(() => root.classList.add('is-ready'))
        .catch(() => {
            root.classList.add('is-ready');
            showError('The payment buttons could not be loaded. Please refresh the page.');
        });

    // Apple Pay / Google Pay (one-off only). They render only on a supporting
    // device + browser; otherwise the containers stay hidden.
    if (!isSubscription) {
        initWalletPay({ root, post, buildPayload, finish, showError, clearError, orderUrl });
    }
}

/* ---------- Apple Pay & Google Pay (via PayPal wallet components) ----------
 * Both reuse the same server order-create + capture endpoints as the buttons —
 * the wallet just replaces the PayPal approval popup. They only ever appear on
 * a device that supports them (Safari/iOS, Chrome/Android with a saved card).
 */
function initWalletPay(ctx) {
    initGooglePay(ctx, ctx.root.querySelector('[data-googlepay-button]'));
    initApplePay(ctx, ctx.root.querySelector('[data-applepay-button]'));
}

async function initGooglePay(ctx, container) {
    if (!container || !window.paypal?.Googlepay || !window.google?.payments?.api) return;

    let config;
    try {
        config = await window.paypal.Googlepay().config();
    } catch {
        return;
    }
    if (!config || !config.isEligible) return;

    // PayPal's own config response has no `environment` field to read here —
    // driven by our own live/sandbox mode instead (see partials/paypal-sdk).
    const client = new google.payments.api.PaymentsClient({ environment: window.NF_GOOGLEPAY_ENV || 'TEST' });
    const ready = await client
        .isReadyToPay({ apiVersion: 2, apiVersionMinor: 0, allowedPaymentMethods: config.allowedPaymentMethods })
        .catch(() => null);
    if (!ready || !ready.result) return;

    const button = client.createButton({
        buttonType: 'donate',
        buttonSizeMode: 'fill',
        onClick: () => onGooglePay(ctx, config, client),
    });
    container.appendChild(button);
    container.hidden = false;
}

async function onGooglePay(ctx, config, client) {
    ctx.clearError();
    try {
        const order = await ctx.post(ctx.orderUrl, ctx.buildPayload());

        const paymentData = await client.loadPaymentData({
            apiVersion: 2,
            apiVersionMinor: 0,
            allowedPaymentMethods: config.allowedPaymentMethods,
            merchantInfo: config.merchantInfo,
            transactionInfo: {
                countryCode: config.countryCode || 'GB',
                currencyCode: order.currency,
                totalPriceStatus: 'FINAL',
                totalPrice: order.amount,
            },
        });

        const confirm = await window.paypal.Googlepay().confirmOrder({
            orderId: order.id,
            paymentMethodData: paymentData.paymentMethodData,
        });

        if (confirm.status === 'APPROVED' || confirm.status === 'PAYER_ACTION_REQUIRED') {
            await ctx.finish({ order_id: order.id });
        } else {
            ctx.showError('Google Pay could not complete the payment.');
        }
    } catch (e) {
        if (e && e.statusCode === 'CANCELED') return; // donor closed the sheet
        ctx.showError('Google Pay could not complete the payment. Please try another method.');
    }
}

async function initApplePay(ctx, container) {
    if (!container || !window.paypal?.Applepay) return;
    if (!window.ApplePaySession || !ApplePaySession.supportsVersion(4) || !ApplePaySession.canMakePayments()) return;

    let config;
    try {
        config = await window.paypal.Applepay().config();
    } catch {
        return;
    }
    if (!config || !config.isEligible) return;

    const button = document.createElement('div');
    button.className = 'nf-applepay-btn';
    button.setAttribute('role', 'button');
    button.setAttribute('tabindex', '0');
    button.setAttribute('aria-label', 'Pay with Apple Pay');
    button.addEventListener('click', () => onApplePay(ctx, config));
    container.appendChild(button);
    container.hidden = false;
}

async function onApplePay(ctx, config) {
    ctx.clearError();

    let order;
    try {
        order = await ctx.post(ctx.orderUrl, ctx.buildPayload());
    } catch (e) {
        ctx.showError(e.message);
        return;
    }

    const session = new ApplePaySession(4, {
        countryCode: config.countryCode || 'GB',
        currencyCode: order.currency,
        merchantCapabilities: config.merchantCapabilities || ['supports3DS'],
        supportedNetworks: config.supportedNetworks || ['visa', 'masterCard', 'amex', 'discover'],
        requiredBillingContactFields: ['name', 'postalAddress'],
        total: { label: window.NF_APP_NAME || 'Donation', amount: order.amount },
    });

    session.onvalidatemerchant = async (event) => {
        try {
            const payload = await window.paypal.Applepay().validateMerchant({ validationUrl: event.validationURL });
            session.completeMerchantValidation(payload.merchantSession);
        } catch {
            session.abort();
            ctx.showError('Apple Pay could not be verified. Please try another method.');
        }
    };

    session.onpaymentauthorized = async (event) => {
        try {
            await window.paypal.Applepay().confirmOrder({
                orderId: order.id,
                token: event.payment.token,
                billingContact: event.payment.billingContact,
            });
            session.completePayment(ApplePaySession.STATUS_SUCCESS);
            await ctx.finish({ order_id: order.id });
        } catch {
            session.completePayment(ApplePaySession.STATUS_FAILURE);
            ctx.showError('Apple Pay could not complete the payment. Please try another method.');
        }
    };

    session.begin();
}

/* ---------- Print buttons ---------- */
function setupPrintButtons() {
    document.querySelectorAll('[data-print-page]').forEach((btn) => {
        btn.addEventListener('click', () => window.print());
    });
}

/* ---------- Toast ---------- */
function showToast(message, isError = false) {
    const toast = document.createElement('div');
    toast.className = `nf-toast${isError ? ' nf-toast--error' : ''}`;
    toast.setAttribute('role', 'status');
    toast.textContent = message;
    document.body.appendChild(toast);

    requestAnimationFrame(() => toast.classList.add('is-visible'));

    setTimeout(() => {
        toast.classList.remove('is-visible');
        setTimeout(() => toast.remove(), 300);
    }, 3200);
}

/* ---------- Click-to-play video cards ---------- */
function setupVideoCards() {
    document.querySelectorAll('[data-video-card]').forEach((card) => {
        const btn = card.querySelector('[data-video-play]');

        // Start the video. `muted` is required for browsers to allow autoplay
        // without a user gesture — on a manual click we play with sound.
        const start = (muted) => {
            if (card.classList.contains('is-playing')) return;

            const src = card.dataset.src;
            const isEmbed = card.dataset.embed === '1';
            if (!src) return;

            let player;
            if (isEmbed) {
                let url = src;
                if (muted) {
                    url += (url.includes('?') ? '&' : '?') + 'mute=1&playsinline=1';
                }
                player = document.createElement('iframe');
                player.src = url;
                player.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture';
                player.setAttribute('allowfullscreen', '');
                player.loading = 'lazy';
            } else {
                player = document.createElement('video');
                player.src = src;
                player.controls = true;
                player.autoplay = true;
                player.playsInline = true;
                player.muted = !!muted;
            }

            card.appendChild(player);
            card.classList.add('is-playing');
        };

        // Manual play (with sound) via the poster's play button.
        if (btn) btn.addEventListener('click', () => start(false));

        // Auto-play (muted) the first time the card scrolls into view — the
        // visitor still gets the controls to unmute or restart.
        if (card.dataset.autoplay === '0') {
            // Upright Facebook reels: wait for the visitor to press play.
        } else if ('IntersectionObserver' in window) {
            const io = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        start(true);
                        io.disconnect();
                    }
                });
            }, { threshold: 0.45 });
            io.observe(card);
        } else {
            start(true);
        }
    });
}

/* ---------- Add-ons popup (payment page) ---------- */
function setupAddonsModal() {
    const modal = document.querySelector('[data-addons-modal]');
    if (!modal) return;

    const open = () => {
        modal.hidden = false;
        requestAnimationFrame(() => modal.classList.add('is-open'));
    };
    const close = () => {
        modal.classList.remove('is-open');
        setTimeout(() => { modal.hidden = true; }, 320);
    };

    // The add-on dropdown carries "cause|amount" in each option; mirror the
    // chosen one into the hidden fields the form actually submits.
    const addonForm = modal.querySelector('[data-addon-form]');
    const addonSelect = modal.querySelector('[data-addon-select]');
    if (addonForm && addonSelect) {
        const causeInput = addonForm.querySelector('[data-addon-cause]');
        const amountInput = addonForm.querySelector('[data-addon-amount]');
        const syncAddon = () => {
            const [cause, amount] = (addonSelect.value || '').split('|');
            if (causeInput) causeInput.value = cause || '';
            if (amountInput) amountInput.value = amount || '';
        };
        addonSelect.addEventListener('change', syncAddon);
        syncAddon();
    }

    document.querySelectorAll('[data-addons-open]').forEach((btn) => btn.addEventListener('click', open));
    modal.querySelectorAll('[data-addons-close]').forEach((btn) => btn.addEventListener('click', close));
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !modal.hidden) close();
    });

    // Re-open automatically after an add so the donor can keep adding.
    if (modal.hasAttribute('data-open')) open();
}

/* ---------- AJAX pagination ----------
 * Any pagination links inside a [data-ajax-pagination] region load the next
 * page in place (no full reload). Uses event delegation, so freshly-swapped
 * pagination links keep working.
 */
function setupAjaxPagination() {
    document.querySelectorAll('[data-ajax-pagination]').forEach((root) => {
        const container = root.querySelector('[data-orphan-list]') || root;

        root.addEventListener('click', async (e) => {
            const link = e.target.closest('a[href]');
            if (!link || !root.contains(link)) return;

            let url;
            try { url = new URL(link.href, window.location.origin); } catch { return; }
            if (!url.searchParams.has('page')) return; // pagination links only

            e.preventDefault();
            container.style.opacity = '0.5';
            container.style.pointerEvents = 'none';

            try {
                const res = await fetch(url.href, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
                    credentials: 'same-origin',
                });
                container.innerHTML = await res.text();
                history.replaceState(null, '', url.href);
                root.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } catch (err) {
                window.location.href = url.href; // fall back to a normal load
            } finally {
                container.style.opacity = '';
                container.style.pointerEvents = '';
            }
        });
    });
}

/* ---------- Postcode -> address finder ----------
 * Region-aware: the donor enters a postcode/ZIP, we look it up server-side
 * (free providers), and they pick their address. Fields auto-fill but stay
 * editable, and manual entry always works if nothing is found.
 */
function setupAddressLookup() {
    document.querySelectorAll('[data-address-finder]').forEach((root) => {
        const postcode = root.querySelector('[data-address-postcode]');
        const findBtn = root.querySelector('[data-address-find]');
        const findLabel = root.querySelector('[data-address-find-label]');
        const msg = root.querySelector('[data-address-msg]');
        // The fields to fill live anywhere in the same form.
        const form = root.closest('form') || document;
        const line1 = form.querySelector('[data-address-line1]');
        const city = form.querySelector('[data-address-city]');
        // The found addresses drop down from the Billing Address field itself,
        // so there is one field the donor can either pick from or type into.
        const optionsEl = form.querySelector('[data-address-options]');
        const optionsToggle = form.querySelector('[data-address-options-toggle]');
        const addressFields = form.querySelector('[data-address-fields]');
        if (!postcode || !findBtn) return;

        // The address fields start hidden; reveal them once there's an address to
        // fill (found or being entered manually). `required` is applied only when
        // visible, so a hidden field can never silently block the submit.
        const revealFields = () => {
            if (addressFields) addressFields.classList.remove('hidden');
            if (line1) line1.setAttribute('required', '');
            if (city) city.setAttribute('required', '');
        };
        // Already visible (e.g. a validation error re-rendered them) → make required.
        if (addressFields && !addressFields.classList.contains('hidden')) revealFields();

        let results = [];

        // These elements are hidden in the markup with Tailwind's `hidden` CLASS
        // (display:none), so setting only the `hidden` property leaves the class
        // in place and the element never appears. Always toggle both.
        const setHidden = (el, hide) => {
            if (!el) return;
            el.hidden = hide;
            el.classList.toggle('hidden', hide);
        };

        // Region drives the expected postcode / ZIP format for instant validation.
        const addrRegion = (root.dataset.addressRegion || window.NF_REGION || 'GB').toUpperCase();
        const FORMATS = {
            GB: /^[A-Za-z]{1,2}\d[A-Za-z\d]?\s*\d[A-Za-z]{2}$/,
            US: /^\d{5}(-\d{4})?$/,
            CA: /^[A-Za-z]\d[A-Za-z]\s*\d[A-Za-z]\d$/,
        };

        // type: 'ok' (green) | 'error' (red) | 'info' (muted)
        const showMsg = (text, type = 'info') => {
            if (!msg) return;
            msg.textContent = text;
            setHidden(msg, !text);
            msg.classList.toggle('text-green-300', type === 'ok');
            msg.classList.toggle('text-red-300', type === 'error');
            msg.classList.toggle('font-semibold', type === 'error');
            msg.classList.toggle('text-white/80', type === 'info');
        };

        const apply = (r) => {
            if (!r) return;
            if (r.line1 && line1) line1.value = r.line1;
            if (r.city && city) city.value = r.city;
            if (r.postcode) postcode.value = r.postcode;
            revealFields();
        };

        // ---- Found-address list, shown under the Billing Address field ----
        const closeOptions = () => {
            setHidden(optionsEl, true);
            if (line1) line1.setAttribute('aria-expanded', 'false');
        };
        const openOptions = () => {
            if (!optionsEl || !optionsEl.children.length) return;
            setHidden(optionsEl, false);
            if (line1) line1.setAttribute('aria-expanded', 'true');
        };

        // Only offer a list when the provider actually returned street-level
        // addresses. postcodes.io returns the town only, so there would be
        // nothing meaningful to pick — the donor just types instead.
        const buildOptions = (list) => {
            if (!optionsEl) return;
            optionsEl.innerHTML = list.map((r, i) =>
                `<li role="option"><button type="button" data-idx="${i}"
                     class="block w-full px-4 py-2 text-left hover:bg-cream">${(r.line1 || r.label || '').replace(/</g, '&lt;')}</button></li>`
            ).join('');
            setHidden(optionsToggle, false);
            optionsToggle?.classList.remove('hidden');
            openOptions();
        };

        if (optionsEl) {
            optionsEl.addEventListener('click', (e) => {
                const btn = e.target.closest('[data-idx]');
                if (!btn) return;
                apply(results[parseInt(btn.dataset.idx, 10)]);
                closeOptions();
                line1?.focus();
            });
        }

        if (optionsToggle) {
            optionsToggle.addEventListener('click', (e) => {
                e.stopPropagation();
                if (optionsEl && optionsEl.classList.contains('hidden')) openOptions();
                else closeOptions();
            });
        }

        if (line1) {
            // Typing means they're entering it themselves — get out of the way.
            line1.addEventListener('input', closeOptions);
            line1.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeOptions(); });
        }

        document.addEventListener('click', (e) => {
            if (!optionsEl) return;
            if (!optionsEl.contains(e.target) && e.target !== line1 && e.target !== optionsToggle) closeOptions();
        });

        const find = async () => {
            const pc = (postcode.value || '').trim();
            const label = addrRegion === 'US' ? 'ZIP code' : 'postcode';
            if (!pc) { showMsg('Please enter your ' + label + ' first.', 'error'); return; }

            // Instant format check — reject an obviously wrong postcode (e.g. a
            // non-UK format) straight away, without hitting the lookup.
            const fmt = FORMATS[addrRegion];
            if (fmt && !fmt.test(pc)) {
                closeOptions();
                showMsg('Invalid ' + label + '. Please check it, or enter your address manually.', 'error');
                return;
            }

            findBtn.disabled = true;
            if (findLabel) findLabel.textContent = 'Searching…';
            closeOptions();
            showMsg('', 'info');

            try {
                const res = await fetch(`/address-lookup?postcode=${encodeURIComponent(pc)}`, {
                    headers: { Accept: 'application/json' }, credentials: 'same-origin',
                });
                const data = await res.json().catch(() => ({}));
                results = Array.isArray(data.results) ? data.results : [];

                if (!res.ok || !results.length) {
                    showMsg('No address found for that ' + label + '. Please check it, or enter your address manually.', 'error');
                    return;
                }

                revealFields();

                const hasStreets = results.some((r) => r.line1);

                if (hasStreets) {
                    // Street-level results — drop them down under Billing Address
                    // so the donor picks one there, or overtypes it.
                    buildOptions(results);
                    showMsg('✓ Addresses found — choose yours in the Billing Address box, or type it.', 'ok');
                } else {
                    // Town-level only (postcodes.io): nothing worth picking, so fill
                    // what we know and let them type the house number and street.
                    apply(results[0]);
                    showMsg('✓ ' + label.charAt(0).toUpperCase() + label.slice(1)
                        + ' found — now add your house number & street in Billing Address.', 'ok');
                    line1?.focus();
                }
            } catch (e) {
                showMsg('Address lookup is unavailable right now — please enter it manually below.', 'error');
            } finally {
                findBtn.disabled = false;
                if (findLabel) findLabel.textContent = 'Find address';
            }
        };

        findBtn.addEventListener('click', find);

        // "Enter address manually" jumps the donor to the editable address fields.
        const manualBtn = root.querySelector('[data-address-manual]');
        if (manualBtn) manualBtn.addEventListener('click', () => {
            revealFields();
            if (line1) { line1.focus(); line1.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
        });

        postcode.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') { e.preventDefault(); hideSuggest(); find(); }
            if (e.key === 'Escape') hideSuggest();
        });

        // ---- Live postcode suggestions as the donor types (free, UK) ----
        const suggestEl = root.querySelector('[data-address-suggest]');
        const hideSuggest = () => { if (suggestEl) { setHidden(suggestEl, true); suggestEl.innerHTML = ''; } };

        if (suggestEl) {
            let suggestTimer;

            postcode.addEventListener('input', () => {
                const q = (postcode.value || '').trim();
                clearTimeout(suggestTimer);
                if (q.length < 2) { hideSuggest(); return; }

                suggestTimer = setTimeout(async () => {
                    try {
                        const res = await fetch(`/address-suggest?q=${encodeURIComponent(q)}`, {
                            headers: { Accept: 'application/json' }, credentials: 'same-origin',
                        });
                        const data = await res.json().catch(() => ({}));
                        const list = Array.isArray(data.suggestions) ? data.suggestions : [];

                        if (!list.length) { hideSuggest(); return; }

                        suggestEl.innerHTML = list.map((pc) =>
                            `<li><button type="button" data-pc="${pc.replace(/"/g, '&quot;')}"
                                 class="block w-full px-4 py-2 text-left hover:bg-cream">${pc.replace(/</g, '&lt;')}</button></li>`
                        ).join('');
                        setHidden(suggestEl, false);
                    } catch { hideSuggest(); }
                }, 250);
            });

            // Pick a suggestion → fill the postcode and look up the town.
            suggestEl.addEventListener('click', (e) => {
                const btn = e.target.closest('[data-pc]');
                if (!btn) return;
                postcode.value = btn.dataset.pc;
                hideSuggest();
                find();
            });

            // Close the list when clicking elsewhere.
            document.addEventListener('click', (e) => {
                if (!root.contains(e.target)) hideSuggest();
            });
        }
    });
}

/* ---------- Whole-number donation amounts ----------
 * Donation "value" fields accept whole numbers only (e.g. 25, 100, 234) — no
 * decimals like 1.1 or 2.4. Non-digits are stripped as the donor types.
 */
function setupWholeNumberInputs() {
    document.querySelectorAll('[data-whole-number]').forEach((input) => {
        const clean = () => {
            const digits = input.value.replace(/[^\d]/g, '').replace(/^0+(?=\d)/, '');
            if (input.value !== digits) input.value = digits;
        };
        input.addEventListener('input', clean);
        // Block the keys that would enter a decimal or exponent.
        input.addEventListener('keydown', (e) => {
            if (['.', ',', 'e', 'E', '+', '-'].includes(e.key)) e.preventDefault();
        });
    });
}

/* ---------- Sticky Quick Donate bar (home) ----------
 * Fixed to the bottom of the viewport, but never over the footer: as the footer
 * scrolls into view the bar lifts to rest exactly on the footer's top edge.
 */
function setupQuickbar() {
    const bar = document.querySelector('[data-quickbar]');
    if (!bar) return;

    const footer = document.querySelector('footer');
    const main = document.querySelector('main');

    const sync = () => {
        // Reserve the bar's own height (+ a small gap) before the footer so the
        // parked bar sits in that space and never covers the last section. Height
        // is measured live, so it also works when the bar stacks tall on mobile.
        const barHeight = bar.offsetHeight;
        if (main) main.style.paddingBottom = (barHeight + 24) + 'px';

        if (!footer) return;
        // Lift the bar to rest on the footer's top edge once it scrolls in.
        const overlap = window.innerHeight - footer.getBoundingClientRect().top;
        bar.style.bottom = (overlap > 0 ? overlap : 0) + 'px';
    };

    sync();
    // Slide it up into view after the first paint.
    requestAnimationFrame(() => bar.classList.add('is-ready'));

    window.addEventListener('scroll', sync, { passive: true });
    window.addEventListener('resize', sync);

    // Mobile: the slim header expands/collapses the form. Re-measure as it opens
    // so the reserved space and footer-parking stay correct.
    const toggle = bar.querySelector('[data-quickbar-toggle]');
    const form = bar.querySelector('[data-quickbar-form]');
    const chevron = bar.querySelector('[data-quickbar-chevron]');
    if (toggle && form) {
        toggle.addEventListener('click', () => {
            const open = form.classList.toggle('is-open');
            toggle.setAttribute('aria-expanded', String(open));
            if (chevron) chevron.style.transform = open ? 'rotate(180deg)' : '';
            sync();
        });
        form.addEventListener('transitionend', sync);
    }
}

/* ---------- Cookie consent ---------- */
function setupCookieConsent() {
    const root = document.querySelector('[data-cookie]');
    if (!root) return;

    const KEY = 'nf_cookie_consent';
    const mainView = root.querySelector('[data-cookie-view="main"]');
    const settingsView = root.querySelector('[data-cookie-view="settings"]');

    const read = () => {
        try {
            return JSON.parse(localStorage.getItem(KEY) || 'null');
        } catch {
            return null;
        }
    };
    const write = (prefs) => {
        try {
            localStorage.setItem(KEY, JSON.stringify({ ...prefs, ts: Date.now() }));
        } catch {
            /* storage disabled — banner simply reappears next visit */
        }
    };

    const show = () => {
        root.hidden = false;
        requestAnimationFrame(() => root.classList.add('is-visible'));
    };
    const hide = () => {
        root.classList.remove('is-visible');
        setTimeout(() => { root.hidden = true; }, 400);
    };

    const view = (name) => {
        if (mainView) mainView.hidden = name !== 'main';
        if (settingsView) settingsView.hidden = name !== 'settings';
    };

    const acceptAll = () => { write({ necessary: true, analytics: true, marketing: true }); hide(); };
    const declineAll = () => { write({ necessary: true, analytics: false, marketing: false }); hide(); };
    const savePrefs = () => {
        const prefs = { necessary: true };
        root.querySelectorAll('[data-cookie-cat]').forEach((cat) => {
            prefs[cat.dataset.cookieCat] = cat.checked;
        });
        write(prefs);
        hide();
    };

    root.querySelector('[data-cookie-accept]')?.addEventListener('click', acceptAll);
    root.querySelector('[data-cookie-reject]')?.addEventListener('click', declineAll);
    root.querySelector('[data-cookie-save]')?.addEventListener('click', savePrefs);
    root.querySelector('[data-cookie-prefs]')?.addEventListener('click', () => view('settings'));
    root.querySelector('[data-cookie-back]')?.addEventListener('click', () => view('main'));

    // Let a footer link (or anything) re-open the preferences later.
    const openSettings = () => {
        const saved = read();
        root.querySelectorAll('[data-cookie-cat]').forEach((cat) => {
            cat.checked = !!(saved && saved[cat.dataset.cookieCat]);
        });
        view('settings');
        show();
    };
    window.openCookieSettings = openSettings;
    document.querySelectorAll('[data-cookie-open]').forEach((btn) => {
        btn.addEventListener('click', (e) => { e.preventDefault(); openSettings(); });
    });

    // First visit (no stored choice) → reveal after a short, polite delay.
    if (!read()) {
        view('main');
        setTimeout(show, 900);
    }
}

/* ---------- Header mini-cart ---------- */
function setupCart() {
    const root = document.querySelector('[data-cart]');
    if (!root) return;

    const toggle = root.querySelector('[data-cart-toggle]');
    const body = root.querySelector('[data-cart-body]');
    const badge = root.querySelector('[data-cart-count]');

    const open = () => {
        root.classList.add('is-open');
        toggle?.setAttribute('aria-expanded', 'true');
    };
    const close = () => {
        root.classList.remove('is-open');
        toggle?.setAttribute('aria-expanded', 'false');
    };

    toggle?.addEventListener('click', (e) => {
        e.stopPropagation();
        root.classList.contains('is-open') ? close() : open();
    });
    root.querySelector('[data-cart-close]')?.addEventListener('click', close);
    document.addEventListener('click', (e) => {
        if (!root.contains(e.target)) close();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') close();
    });

    const setBadge = (count) => {
        if (!badge) return;
        badge.textContent = count;
        badge.classList.toggle('hidden', !count);
        badge.classList.remove('is-bumped');
        void badge.offsetWidth; // force reflow so the animation restarts
        badge.classList.add('is-bumped');
    };

    const refresh = (data) => {
        if (body && typeof data.html === 'string') body.innerHTML = data.html;
        setBadge(data.count);
        // Keep the shop toolbar "Bag" badge in sync (product count only).
        if (data.product_count !== undefined) {
            document.querySelectorAll('[data-shopbag-count]').forEach((b) => {
                b.textContent = data.product_count;
                b.classList.toggle('hidden', !data.product_count);
            });
        }
        bindRemoveForms();
    };

    const post = async (form) => {
        const res = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            credentials: 'same-origin',
        });
        return { ok: res.ok, status: res.status, data: await res.json().catch(() => ({})) };
    };

    // Remove + quantity forms live inside the panel, so rebind after every refresh.
    function bindRemoveForms() {
        root.querySelectorAll('form[data-cart-remove], form[data-cart-qty]').forEach((form) => {
            if (form.dataset.bound) return;
            form.dataset.bound = '1';

            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                try {
                    const { ok, data } = await post(form);
                    if (!ok) throw new Error('failed');
                    refresh(data);
                } catch {
                    form.submit();
                }
            });
        });
    }
    bindRemoveForms();

    // Any "add to basket" form on any page — donations AND shop products — feeds the
    // one header basket. Except forms marked to full-reload (payment-page add-ons need
    // the server-rendered summary to refresh).
    document.querySelectorAll('form[action$="/donate/add"]:not([data-cart-skip]), form[action$="/shop/cart/add"]').forEach((form) => {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();

            const btn = form.querySelector('[type="submit"]');
            const isAddCart = !!(btn && btn.classList.contains('nf-addcart'));
            const original = btn ? btn.innerHTML : '';
            if (btn) btn.disabled = true;

            try {
                const { ok, status, data } = await post(form);

                if (status === 422) {
                    const first = Object.values(data.errors ?? {})[0]?.[0] ?? 'Please check your amount.';
                    showToast(first, true);
                    if (btn) btn.disabled = false;
                    return;
                }
                if (!ok) throw new Error('failed');

                refresh(data);
                open();
                showToast(data.message ?? 'Added to your basket.');

                // Preserve the animated "Added ✓" feedback on shop Add to Cart buttons.
                if (isAddCart && btn) {
                    btn.classList.add('is-added');
                    btn.innerHTML = '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"/></svg> Added';
                    setTimeout(() => { btn.innerHTML = original; btn.classList.remove('is-added'); btn.disabled = false; }, 1400);
                } else if (btn) {
                    btn.disabled = false;
                }
            } catch {
                form.submit(); // no JS / network trouble: fall back to a normal post
            }
        });
    });
}

/* ---------- Scroll-to-top with circular progress ring ---------- */
function setupScrollTop() {
    const btn = document.getElementById('scrollTop');
    if (!btn) return;

    const progress = btn.querySelector('.nf-scrolltop__progress');
    const CIRCUMFERENCE = 131.95; // 2 * π * r (r = 21)
    let ticking = false;

    const update = () => {
        const scrollTop = window.scrollY || document.documentElement.scrollTop;
        const scrollable = document.documentElement.scrollHeight - document.documentElement.clientHeight;
        const ratio = scrollable > 0 ? Math.min(scrollTop / scrollable, 1) : 0;

        if (progress) {
            progress.style.strokeDashoffset = String(CIRCUMFERENCE * (1 - ratio));
        }
        btn.classList.toggle('is-visible', scrollTop > 250);
        ticking = false;
    };

    const onScroll = () => {
        if (!ticking) {
            window.requestAnimationFrame(update);
            ticking = true;
        }
    };

    btn.addEventListener('click', () => {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });

    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll);
    update();
}

/* ---------- Donation widget choice groups (frequency + amount) ---------- */
function setupChoiceGroups() {
    document.querySelectorAll('[data-choice-group]').forEach((group) => {
        const btns = [...group.querySelectorAll('[data-choice]')];
        const input = group.querySelector('[data-choice-input]');

        btns.forEach((btn) => {
            btn.addEventListener('click', () => {
                btns.forEach((b) => b.classList.remove('is-selected'));
                btn.classList.add('is-selected');

                // Mirror the selection into the hidden field so the form submits it.
                if (input && btn.dataset.value !== undefined) {
                    input.value = btn.dataset.value;
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });
        });
    });

    setupCustomAmount();
    setupFrequencyAmounts();
}

/* ---------- Swap preset amounts when One-Off ↔ Monthly is toggled ----------
   Each preset button carries data-oneoff / data-monthly; the shown price and its
   value follow the chosen frequency, so a one-off gift and a monthly gift never
   share the same prices. */
function setupFrequencyAmounts() {
    document.querySelectorAll('[data-donate-form]').forEach((form) => {
        const freqInput = form.querySelector('input[name="frequency"]');
        const presetBtns = [...form.querySelectorAll('[data-choice][data-oneoff]')];
        const amountInput = form.querySelector('[data-amount-input]');
        if (!freqInput || !presetBtns.length || !amountInput) return;

        freqInput.addEventListener('change', () => {
            const monthly = freqInput.value === 'monthly';
            presetBtns.forEach((btn) => {
                const val = monthly ? btn.dataset.monthly : btn.dataset.oneoff;
                btn.dataset.value = val;
                btn.textContent = (window.NF_CURRENCY || '£') + val;
            });
            // Keep the highlighted preset's price in sync (unless "Other" is active).
            const selected = presetBtns.find((b) => b.classList.contains('is-selected'));
            if (selected) amountInput.value = selected.dataset.value;
        });
    });
}

/* ---------- "Other" amount field on the donate widget ---------- */
function setupCustomAmount() {
    document.querySelectorAll('[data-donate-form]').forEach((form) => {
        const amount = form.querySelector('[data-amount-input]');
        const wrap = form.querySelector('[data-custom-amount]');
        const custom = form.querySelector('[data-custom-amount-input]');
        if (!amount || !wrap || !custom) return;

        amount.addEventListener('change', () => {
            const isOther = amount.value === 'other';
            wrap.classList.toggle('hidden', !isOther);

            if (isOther) {
                // Hand control of the amount over to the typed value.
                amount.value = custom.value || '';
                custom.focus();
            }
        });

        custom.addEventListener('input', () => {
            amount.value = custom.value;
        });
    });
}

/* ---------- Reference-style donation panel (One-Off / Monthly / Yearly) ---------- */
function setupDonatePanel() {
    document.querySelectorAll('[data-donate-panel]').forEach((panel) => {
        const freqBtns = [...panel.querySelectorAll('[data-freq]')];
        const freqInput = panel.querySelector('[data-freq-input]');
        const amtInput = panel.querySelector('[data-amt-input]');
        const oneoffWrap = panel.querySelector('[data-amt-oneoff]');
        const oneoffBtns = [...panel.querySelectorAll('[data-amt]')];
        const customWrap = panel.querySelector('[data-amt-custom]');
        const customInput = panel.querySelector('[data-amt-custom-input]');
        const recurringWrap = panel.querySelector('[data-amt-recurring]');
        const recurringInput = panel.querySelector('[data-amt-recurring-input]');
        const monthly = panel.dataset.monthly || '30';
        const yearly = panel.dataset.yearly || String((parseInt(monthly, 10) || 30) * 12);
        if (!freqInput || !amtInput) return;

        const setAmount = (v) => { amtInput.value = v; };

        // One-off: show the preset boxes; the amount follows the selected box
        // (or the typed "Other" value).
        function showOneOff() {
            oneoffWrap.classList.remove('hidden');
            recurringWrap.classList.add('hidden');
            const sel = oneoffBtns.find((b) => b.classList.contains('is-selected'));
            if (sel && sel.dataset.amt === 'other') {
                customWrap.classList.remove('hidden');
                setAmount(customInput.value || '');
            } else {
                customWrap.classList.add('hidden');
                setAmount(sel ? sel.dataset.amt : amtInput.value);
            }
        }
        // Monthly / Yearly: a single amount field, pre-filled with the default.
        function showRecurring(freq) {
            oneoffWrap.classList.add('hidden');
            customWrap.classList.add('hidden');
            recurringWrap.classList.remove('hidden');
            recurringInput.value = freq === 'yearly' ? yearly : monthly;
            setAmount(recurringInput.value);
        }

        freqBtns.forEach((b) => b.addEventListener('click', () => {
            const freq = b.dataset.freq;
            freqInput.value = freq;
            freqBtns.forEach((x) => x.classList.toggle('is-selected', x === b));
            if (freq === 'one-off') showOneOff();
            else showRecurring(freq);
        }));

        oneoffBtns.forEach((b) => b.addEventListener('click', () => {
            oneoffBtns.forEach((x) => x.classList.toggle('is-selected', x === b));
            if (b.dataset.amt === 'other') {
                customWrap.classList.remove('hidden');
                customInput.focus();
                setAmount(customInput.value || '');
            } else {
                customWrap.classList.add('hidden');
                setAmount(b.dataset.amt);
            }
        }));

        if (customInput) customInput.addEventListener('input', () => setAmount(customInput.value || ''));
        if (recurringInput) recurringInput.addEventListener('input', () => setAmount(recurringInput.value || ''));

        // Cause chosen via buttons (instead of the dropdown).
        const causeInput = panel.querySelector('[data-cause-input]');
        const causeBtns = [...panel.querySelectorAll('[data-cause]')];

        // Optional second dropdown (Sadaqah / Zakat / Lillah). The basket holds
        // one cause string per line, so the two choices are combined into it as
        // "<cause> (<fund>)" — see the note in partials/donate-panel.blade.php.
        const fundInput = panel.querySelector('[data-fund-input]');

        const syncCause = () => {
            if (!causeInput) return;
            const sel = causeBtns.find((x) => x.classList.contains('is-selected'));
            const base = sel ? sel.dataset.cause : causeInput.dataset.base || '';
            const fund = fundInput ? fundInput.value : '';
            causeInput.value = fund ? `${base} (${fund})` : base;
        };

        causeBtns.forEach((b) => b.addEventListener('click', () => {
            causeBtns.forEach((x) => x.classList.toggle('is-selected', x === b));
            syncCause();
        }));

        if (fundInput) {
            // Set the value here too rather than reading what setupCustomSelects
            // wrote, so this doesn't depend on which listener runs first.
            const fundRoot = fundInput.closest('[data-cselect]');
            fundRoot?.querySelectorAll('.nf-cselect__opt').forEach((opt) => {
                opt.addEventListener('click', () => {
                    fundInput.value = opt.getAttribute('data-value') || opt.textContent.trim();
                    syncCause();
                });
            });
        }
    });
}

/* ---------- Shop: add-to-bag (AJAX) + qty steppers ---------- */
function shopToast(message) {
    let el = document.querySelector('[data-shop-toast]');
    if (!el) {
        el = document.createElement('div');
        el.setAttribute('data-shop-toast', '');
        el.className = 'fixed bottom-6 left-1/2 z-[120] flex -translate-x-1/2 items-center gap-3 rounded-full bg-navy-dark px-5 py-2.5 text-sm font-semibold text-white shadow-xl opacity-0 transition-opacity duration-300';
        document.body.appendChild(el);
    }
    el.innerHTML = '';
    const text = document.createElement('span');
    text.textContent = message;
    el.appendChild(text);
    const link = document.createElement('a');
    link.href = '/shop/cart';
    link.textContent = 'View bag →';
    link.className = 'shrink-0 rounded-full bg-white/15 px-3 py-1 text-xs font-bold text-white transition hover:bg-white/25';
    el.appendChild(link);

    requestAnimationFrame(() => el.classList.remove('opacity-0'));
    clearTimeout(el._t);
    el._t = setTimeout(() => el.classList.add('opacity-0'), 3400);
}

function setupShopBag() {
    const root = document.querySelector('[data-shopbag]');
    const badges = document.querySelectorAll('[data-shopbag-count]');

    const post = async (form) => {
        const res = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            credentials: 'same-origin',
        });
        return { ok: res.ok, data: await res.json().catch(() => ({})) };
    };

    const setBadge = (count) => {
        badges.forEach((b) => {
            b.textContent = count;
            b.classList.toggle('hidden', !count);
            b.classList.remove('is-bumped');
            void b.offsetWidth; // restart the bump animation
            b.classList.add('is-bumped');
        });
    };

    let open = () => {};
    let refresh = (d) => setBadge(d.count);

    // Header mini-bag popup (open/close + live item list).
    if (root) {
        const panelBody = root.querySelector('[data-shopbag-body]');
        const toggle = root.querySelector('[data-shopbag-toggle]');
        const close = () => { root.classList.remove('is-open'); toggle?.setAttribute('aria-expanded', 'false'); };
        open = () => { root.classList.add('is-open'); toggle?.setAttribute('aria-expanded', 'true'); };

        toggle?.addEventListener('click', (e) => { e.stopPropagation(); root.classList.contains('is-open') ? close() : open(); });
        root.querySelector('[data-shopbag-close]')?.addEventListener('click', close);
        document.addEventListener('click', (e) => { if (!root.contains(e.target)) close(); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });

        const bindRemove = () => {
            root.querySelectorAll('form[data-shopbag-remove]').forEach((form) => {
                if (form.dataset.bound) return;
                form.dataset.bound = '1';
                form.addEventListener('submit', async (e) => {
                    e.preventDefault();
                    try {
                        const { ok, data } = await post(form);
                        if (!ok) throw new Error('failed');
                        refresh(data);
                    } catch { form.submit(); }
                });
            });
        };

        refresh = (d) => {
            if (panelBody && typeof d.html === 'string') panelBody.innerHTML = d.html;
            setBadge(d.count);
            bindRemove();
        };
        bindRemove();
    }

    // Product "Add to Cart" forms are handled by the unified header basket (setupCart),
    // so nothing else to bind here — the header mini-bag popup was replaced by the
    // single header basket used for both donations and shop items.
}

function setupQtyStepper() {
    document.querySelectorAll('[data-qty-input]').forEach((input) => {
        const scope = input.closest('form') || input.parentElement;
        scope?.querySelector('[data-qty-dec]')?.addEventListener('click', () => {
            input.value = Math.max(1, (parseInt(input.value, 10) || 1) - 1);
        });
        scope?.querySelector('[data-qty-inc]')?.addEventListener('click', () => {
            input.value = Math.min(20, (parseInt(input.value, 10) || 1) + 1);
        });
    });
}

/* ---------- Scroll-in reveal animation ---------- */
function setupReveal() {
    const els = document.querySelectorAll('.nf-reveal');
    if (!els.length) return;

    // Optional per-element stagger via data-reveal-delay="<ms>" in the markup
    // (kept out of an inline `style` so editors don't lint the Blade expression).
    els.forEach((el) => {
        if (el.dataset.revealDelay) el.style.transitionDelay = `${el.dataset.revealDelay}ms`;
    });

    if (!('IntersectionObserver' in window)) {
        els.forEach((el) => el.classList.add('is-visible'));
        return;
    }

    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        },
        { threshold: 0.15 }
    );

    els.forEach((el) => observer.observe(el));
}

/* ---------- Tabs (About page: About & History / Vision / Mission) ---------- */
function setupTabs() {
    document.querySelectorAll('[data-tabs]').forEach((root) => {
        const btns = [...root.querySelectorAll('[data-tab-btn]')];
        const panels = [...root.querySelectorAll('[data-tab-panel]')];
        if (!btns.length) return;

        btns.forEach((btn) => {
            btn.addEventListener('click', () => {
                const key = btn.getAttribute('data-tab-btn');
                btns.forEach((b) => b.classList.toggle('is-active', b === btn));
                panels.forEach((p) => p.classList.toggle('hidden', p.getAttribute('data-tab-panel') !== key));
            });
        });
    });
}

/* ---------- Mobile menu ---------- */
function setupMobileMenu() {
    const toggle = document.querySelector('[data-menu-toggle]');
    const panel = document.querySelector('[data-menu-panel]');
    if (!toggle || !panel) return;

    const header = document.querySelector('[data-header]');
    const backdrop = document.querySelector('[data-menu-backdrop]');

    const setOpen = (open) => {
        panel.classList.toggle('is-open', open);
        toggle.classList.toggle('is-open', open);
        backdrop?.classList.toggle('is-open', open);
        toggle.setAttribute('aria-expanded', String(open));
        // Force the transparent header solid while the drawer is out.
        header?.classList.toggle('is-menu-open', open);
        // Stop the page scrolling behind the drawer.
        document.body.classList.toggle('nf-noscroll', open);
    };

    toggle.addEventListener('click', () => setOpen(!panel.classList.contains('is-open')));
    backdrop?.addEventListener('click', () => setOpen(false));

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && panel.classList.contains('is-open')) setOpen(false);
    });

    // Following a link should leave the drawer closed behind it.
    panel.querySelectorAll('a').forEach((a) => a.addEventListener('click', () => setOpen(false)));

    // The drawer is mobile-only; if the viewport grows to desktop while it's
    // open, drop it so the body scroll lock doesn't strand the page.
    window.addEventListener('resize', () => {
        if (window.innerWidth >= 1024 && panel.classList.contains('is-open')) setOpen(false);
    }, { passive: true });
}

/* ---------- Mobile sub-nav accordions ("Who We Are" etc.) ---------- */
function setupSubnav() {
    document.querySelectorAll('[data-subnav-toggle]').forEach((toggle) => {
        const panel = toggle.parentElement.querySelector('[data-subnav]');
        const chev = toggle.querySelector('[data-subnav-chev]');
        if (!panel) return;

        toggle.addEventListener('click', () => {
            const open = panel.classList.toggle('hidden') === false;
            panel.classList.toggle('flex', open);
            toggle.setAttribute('aria-expanded', String(open));
            if (chev) chev.style.transform = open ? 'rotate(180deg)' : '';
        });
    });
}

/* ---------- Slide carousel (one slide per view: hero, appeals) ---------- */
function setupSlideCarousel(root, autoMs = 0) {
    if (!root) return;
    const track = root.querySelector('[data-track]');
    const slides = [...root.querySelectorAll('[data-slide]')];
    if (!track || slides.length === 0) return;

    let index = 0;

    // Optional indicator dots
    const dotsWrap = root.querySelector('[data-dots]');
    const dots = [];
    if (dotsWrap) {
        dotsWrap.innerHTML = '';
        slides.forEach((_, i) => {
            const dot = document.createElement('button');
            dot.type = 'button';
            dot.className = 'nf-dot';
            dot.setAttribute('aria-label', `Go to slide ${i + 1}`);
            dot.addEventListener('click', () => go(i));
            dotsWrap.appendChild(dot);
            dots.push(dot);
        });
    }

    const go = (i) => {
        index = (i + slides.length) % slides.length;
        track.style.transform = `translateX(-${index * 100}%)`;
        dots.forEach((d, n) => d.classList.toggle('is-active', n === index));
        slides.forEach((s, n) => s.classList.toggle('is-active', n === index));
    };

    // Nothing to navigate or auto-advance to with just one slide — but it
    // still needs go(0) below to reveal its content (title/subtitle/button
    // fade in only once .is-active is applied).
    if (slides.length > 1) {
        root.querySelector('[data-prev]')?.addEventListener('click', () => go(index - 1));
        root.querySelector('[data-next]')?.addEventListener('click', () => go(index + 1));
    }

    go(0);

    if (autoMs > 0 && slides.length > 1) {
        let timer = setInterval(() => go(index + 1), autoMs);
        root.addEventListener('mouseenter', () => clearInterval(timer));
        root.addEventListener('mouseleave', () => (timer = setInterval(() => go(index + 1), autoMs)));
    }
}

/* ---------- Track carousel (causes) ---------- */
function setupTrackCarousel(root) {
    if (!root) return;
    const track = root.querySelector('[data-track]');
    const cards = [...root.querySelectorAll('[data-card]')];
    if (!track || cards.length === 0) return;

    let index = 0;

    const perView = () => {
        const w = window.innerWidth;
        if (w >= 1024) return 4;
        if (w >= 640) return 2;
        return 1;
    };

    const maxIndex = () => Math.max(0, cards.length - perView());

    const update = () => {
        index = Math.min(index, maxIndex());
        // Each step moves exactly one card width (100 / cards-per-view)
        const offset = index * (100 / perView());
        track.style.transform = `translateX(-${offset}%)`;
    };

    root.querySelector('[data-prev]')?.addEventListener('click', () => {
        index = Math.max(0, index - 1);
        update();
    });
    root.querySelector('[data-next]')?.addEventListener('click', () => {
        index = Math.min(maxIndex(), index + 1);
        update();
    });

    window.addEventListener('resize', update);
    update();
}
