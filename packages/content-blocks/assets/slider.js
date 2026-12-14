/**
 * Controls, autoplay, gliding and dragging for a slider section, or a block's
 * `[data-cb-slider]` container. CSS decides where it is one; this reads it.
 *
 * @see docs/internals/rendering.md#the-slider
 */
const instances = new WeakMap();
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
// Continuous scrolling: share of the speed kept on hover by default, and how
// long it holds after a hand moves it, at the end, and back at the start.
const HOVER_SPEED = 25;
const RESUME_MS = 1500;
const END_PAUSE_MS = 1500;
const START_PAUSE_MS = 800;
// A smooth scroll back that has not arrived by then jumps.
const REWIND_MAX_MS = 3000;

function focusVisible(node) {
    try {
        return node.matches(':focus-visible');
    } catch (_) {
        return true;
    }
}

function parseConfig(host) {
    try {
        const config = JSON.parse(host.getAttribute('data-cb-slider') || '{}');
        return config && typeof config === 'object' ? config : {};
    } catch (_) {
        return {};
    }
}

function label(config, key, fallback, n, count) {
    const labels = config.labels || {};
    const raw = typeof labels[key] === 'string' ? labels[key] : fallback;
    return raw.replace('%n%', String(n)).replace('%count%', String(count));
}

// A mouse moved less than this is a click, not a drag.
const DRAG_THRESHOLD = 4;

function makeButton(className, text, ariaLabel) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = className;
    if (text) button.textContent = text;
    button.setAttribute('aria-label', ariaLabel);
    return button;
}

/** A section scrolls its row; a block, the track it marks. */
function trackOf(host) {
    return host.classList.contains('cb-section')
        ? host.querySelector(':scope > .cb-row')
        : host.querySelector(':scope > .cb-slider__track');
}

class Slider {
    constructor(host) {
        this.host = host;
        this.isSection = host.classList.contains('cb-section');
        this.raw = host.getAttribute('data-cb-slider');
        this.config = parseConfig(host);
        this.row = trackOf(host);
        this.active = false;
        this.hovered = false;
        this.focused = false;
        this.keyboardFocus = false;
        this.timer = null;
        this.frame = null;
        this.positions = [];
        this.slideList = [];
        this.marked = new Set();
        this.signature = '';

        const config = this.config;
        this.speed = Math.max(0, Number(config.continuous) || 0);
        const hover = Number(config.hoverSpeed ?? HOVER_SPEED);
        this.hoverFactor = Number.isFinite(hover)
            ? Math.min(Math.max(hover, 0), 100) / 100
            : HOVER_SPEED / 100;
        this.direction = config.direction === 'backward' ? -1 : 1;
        this.autoplay = this.speed > 0 ? 0 : Number(config.autoplay) || 0;
        this.pageStep = config.step === 'page';
        this.userPaused = false;
        this.gliding = false;
        this.unsnapped = new Set();
        this.glideFrame = null;
        this.lastTick = null;
        this.started = false;
        this.holdUntil = 0;
        this.offset = 0;
        this.written = 0;
        this.rewinding = false;
        this.rewindStart = null;
        this.visible = true;
        this.dragAllowed = false;
        this.dragging = false;
        this.drag = null;
        this.quietUntil = 0;

        this.buildControls();

        this.onScroll = () => {
            if (this.frame !== null) return;
            this.frame = requestAnimationFrame(() => {
                this.frame = null;
                this.sync();
            });
        };
        this.onEnter = () => { this.hovered = true; this.schedule(); };
        this.onLeave = () => { this.hovered = false; this.schedule(); };
        this.onFocusIn = (event) => {
            this.focused = true;
            // A click focuses its arrow: only the keyboard stops a glide.
            this.keyboardFocus = focusVisible(event.target);
            this.schedule();
        };
        this.onFocusOut = () => {
            this.focused = false;
            this.keyboardFocus = false;
            this.schedule();
        };
        this.onVisibility = () => this.schedule();
        this.onHand = () => this.hold();
        this.tick = (now) => this.glide(now);
        this.onPointerDown = (event) => this.dragStart(event);
        this.onPointerMove = (event) => this.dragMove(event);
        this.onPointerUp = (event) => this.dragEnd(event);
        this.onNativeDrag = (event) => {
            if (this.dragAllowed) event.preventDefault();
        };
        // The click that ends a drag must not follow a link under it.
        this.onClick = (event) => {
            if (performance.now() < this.quietUntil) {
                event.preventDefault();
                event.stopPropagation();
            }
        };

        this.row.addEventListener('scroll', this.onScroll, { passive: true });
        host.addEventListener('pointerenter', this.onEnter);
        host.addEventListener('pointerleave', this.onLeave);
        host.addEventListener('focusin', this.onFocusIn);
        host.addEventListener('focusout', this.onFocusOut);
        document.addEventListener('visibilitychange', this.onVisibility);
        reducedMotion.addEventListener?.('change', this.onVisibility);
        if (this.speed > 0) {
            this.row.addEventListener('pointerdown', this.onHand, { passive: true });
            this.row.addEventListener('wheel', this.onHand, { passive: true });
            if (typeof IntersectionObserver === 'function') {
                this.viewport = new IntersectionObserver((entries) => {
                    this.visible = entries[entries.length - 1].isIntersecting;
                    this.schedule();
                });
                this.viewport.observe(this.row);
            }
        }
        if (config.drag === true) {
            this.row.addEventListener('pointerdown', this.onPointerDown);
            this.row.addEventListener('pointermove', this.onPointerMove);
            this.row.addEventListener('pointerup', this.onPointerUp);
            this.row.addEventListener('pointercancel', this.onPointerUp);
            this.row.addEventListener('dragstart', this.onNativeDrag);
            this.row.addEventListener('click', this.onClick, true);
        }
        this.observer = new ResizeObserver(() => this.refresh());
        this.observer.observe(this.row);
        this.refresh();
    }

    /** Pause, arrows and the indicator, in that order. */
    buildControls() {
        const config = this.config;
        const controls = config.controls || 'both';
        this.controls = document.createElement('div');
        this.controls.className = 'cb-slider__controls';
        if ((this.speed > 0 || this.autoplay > 0) && config.pauseButton !== false) {
            this.pauseButton = makeButton('cb-slider__pause', '', '');
            this.pauseButton.addEventListener('click', () => {
                this.userPaused = !this.userPaused;
                this.paintPause();
                this.schedule();
            });
            this.paintPause();
        }
        if (controls === 'both' || controls === 'arrows') {
            this.prev = makeButton(
                'cb-slider__arrow cb-slider__arrow--prev',
                '‹',
                label(config, 'previous', 'Previous slide'),
            );
            this.next = makeButton(
                'cb-slider__arrow cb-slider__arrow--next',
                '›',
                label(config, 'next', 'Next slide'),
            );
            this.prev.addEventListener('click', () => this.step(-1));
            this.next.addEventListener('click', () => this.step(1));
        }
        if (controls === 'both' || controls === 'dots') {
            if (config.indicator === 'counter') {
                this.counter = document.createElement('span');
                this.counter.className = 'cb-slider__counter';
            } else if (config.indicator === 'progress') {
                this.progress = document.createElement('div');
                this.progress.className = 'cb-slider__progress';
                this.progress.setAttribute('aria-hidden', 'true');
                const bar = document.createElement('span');
                bar.className = 'cb-slider__progress-bar';
                this.progress.appendChild(bar);
            } else {
                this.dots = document.createElement('div');
                this.dots.className = 'cb-slider__dots';
            }
        }
        const indicator = this.dots || this.counter || this.progress;
        [this.pauseButton, this.prev, indicator, this.next].forEach((node) => {
            if (node) this.controls.appendChild(node);
        });
        if (this.controls.childElementCount > 0) this.row.after(this.controls);
    }

    paintPause() {
        const paused = this.userPaused;
        this.pauseButton.textContent = paused ? '▶' : '❚❚';
        this.pauseButton.setAttribute('aria-label', paused
            ? label(this.config, 'play', 'Play the slider')
            : label(this.config, 'pause', 'Pause the slider'));
    }

    /** What a patch can change without resizing the row. */
    currentSignature() {
        return `${this.host.className}|${this.row.childElementCount}`;
    }

    /** Live slides in visual order; hidden ones (deletions) are skipped. */
    slides() {
        return Array.from(this.row.children)
            .filter((node) => !this.isSection || node.classList.contains('cb-col'))
            .filter((node) => node.getClientRects().length > 0)
            .sort((a, b) => a.offsetLeft - b.offsetLeft);
    }

    refresh() {
        // Re-added: a builder patch copies the server's class list over it.
        if (this.controls.childElementCount > 0) {
            this.host.classList.add('cb-slider--enhanced');
        }
        const snap = getComputedStyle(this.row).scrollSnapType;
        const active = snap.indexOf('x') !== -1;
        const slides = active ? this.slides() : [];
        if (active !== this.active) {
            this.active = active;
            this.toggleRow(active);
        }

        // One stop per slide the row can actually scroll to, the end included.
        const max = this.row.scrollWidth - this.row.clientWidth;
        const origin = slides.length > 0 ? slides[0].offsetLeft : 0;
        const stops = [];
        for (const slide of slides) {
            const left = Math.min(slide.offsetLeft - origin, max);
            if (stops.length === 0 || left - stops[stops.length - 1] > 1) {
                stops.push(left);
            }
        }
        this.positions = stops;
        this.slideList = slides;
        this.markSlides(slides);

        this.buildDots();
        this.sync();
        this.schedule();
        this.signature = this.currentSignature();
    }

    toggleRow(active) {
        if (active) {
            this.row.setAttribute('role', 'region');
            this.row.setAttribute(
                'aria-roledescription',
                label(this.config, 'carousel', 'carousel'),
            );
            this.row.tabIndex = 0;
            return;
        }
        ['role', 'aria-roledescription', 'tabindex'].forEach((name) => {
            this.row.removeAttribute(name);
        });
    }

    /** Accordion panels keep their own region role and label. */
    markSlides(slides) {
        for (const slide of this.marked) {
            if (slides.includes(slide)) continue;
            slide.removeAttribute('aria-roledescription');
            if (!slide.hasAttribute('aria-labelledby')) {
                slide.removeAttribute('role');
                slide.removeAttribute('aria-label');
            }
            this.marked.delete(slide);
        }
        const roledescription = label(this.config, 'slide', 'slide');
        slides.forEach((slide, i) => {
            slide.setAttribute('aria-roledescription', roledescription);
            if (!slide.hasAttribute('aria-labelledby')) {
                slide.setAttribute('role', 'group');
                slide.setAttribute('aria-label', `${i + 1} / ${slides.length}`);
            }
            this.marked.add(slide);
        });
    }

    buildDots() {
        if (!this.dots) return;
        const count = this.positions.length;
        if (this.dots.childElementCount === count) return;
        this.dots.replaceChildren();
        for (let i = 0; i < count; i++) {
            const dot = makeButton(
                'cb-slider__dot',
                '',
                label(this.config, 'goto', 'Go to slide %n%', i + 1, count),
            );
            dot.addEventListener('click', () => this.goTo(i));
            this.dots.appendChild(dot);
        }
    }

    current() {
        const left = this.row.scrollLeft;
        let best = 0;
        this.positions.forEach((position, i) => {
            const distance = Math.abs(position - left);
            if (distance < Math.abs(this.positions[best] - left)) best = i;
        });
        return best;
    }

    sync() {
        const index = this.current();
        const last = this.positions.length - 1;
        if (this.dots) {
            Array.from(this.dots.children).forEach((dot, i) => {
                dot.setAttribute('aria-current', i === index ? 'true' : 'false');
            });
        }
        const left = this.row.scrollLeft;
        const max = this.row.scrollWidth - this.row.clientWidth;
        if (this.counter) {
            const count = this.positions.length;
            this.counter.textContent = `${index + 1} / ${count}`;
            this.counter.setAttribute('aria-label', label(
                this.config, 'counter', 'Slide %n% of %count%', index + 1, count,
            ));
        }
        if (this.progress) {
            const ratio = max > 0 ? Math.min(Math.max(left / max, 0), 1) : 0;
            this.progress.style.setProperty('--cb-slider-progress', String(ratio));
        }
        // Between two stops, a free row can still go either way.
        const free = this.gliding || this.dragging;
        const atStart = free ? left <= 1 : index <= 0;
        const atEnd = free ? left >= max - 1 : index >= last;
        if (this.prev) this.prev.disabled = !this.config.loop && atStart;
        if (this.next) this.next.disabled = !this.config.loop && atEnd;
    }

    goTo(index) {
        const left = this.positions[index];
        if (left === undefined) return;
        if (this.gliding) {
            this.hold();
            this.rewinding = false;
        }
        const behavior = reducedMotion.matches ? 'auto' : 'smooth';
        this.row.scrollTo({ left, behavior });
    }

    /** Slides a whole view holds: what a page step moves. */
    perPage() {
        const [first, second] = this.slideList;
        if (!this.pageStep || !first || !second) return 1;
        const pitch = second.offsetLeft - first.offsetLeft;
        if (pitch <= 0) return 1;
        return Math.max(1, Math.round(this.row.clientWidth / pitch));
    }

    step(delta, wrap = this.config.loop) {
        const last = this.positions.length - 1;
        const size = this.perPage();
        let index;
        if (this.gliding) {
            // The next card in that direction, not the nearest one plus one.
            const left = this.row.scrollLeft;
            if (delta > 0) {
                index = this.positions.findIndex((position) => position > left + 1);
                index = index === -1 ? (wrap ? 0 : last) : Math.min(index + size - 1, last);
            } else {
                index = this.positions.findLastIndex((position) => position < left - 1);
                index = index === -1 ? (wrap ? last : 0) : Math.max(index - size + 1, 0);
            }
        } else {
            // A page short of the end goes to the end before it wraps.
            const from = this.current();
            index = from + delta * size;
            if (index > last) index = from === last && wrap ? 0 : last;
            if (index < 0) index = from === 0 && wrap ? last : 0;
        }
        this.goTo(index);
    }

    /** Holds a glide for a while: a hand or a control just moved the row. */
    hold() {
        this.holdUntil = performance.now() + RESUME_MS;
        this.rewindStart = null;
    }

    /** Snapping would pull every small step, or a drag, back to a card. */
    applySnap() {
        const slides = this.gliding || this.dragging ? this.slideList : [];
        for (const slide of this.unsnapped) {
            if (slides.includes(slide)) continue;
            slide.style.scrollSnapAlign = '';
            this.unsnapped.delete(slide);
        }
        for (const slide of slides) {
            slide.style.scrollSnapAlign = 'none';
            this.unsnapped.add(slide);
        }
    }

    setGliding(on) {
        this.gliding = on;
        this.applySnap();
        this.host.classList.toggle('cb-slider--continuous', on);
    }

    dragStart(event) {
        if (!this.dragAllowed || event.pointerType !== 'mouse' || event.button !== 0) return;
        this.drag = {
            id: event.pointerId,
            x: event.clientX,
            left: this.row.scrollLeft,
            moved: false,
        };
    }

    dragMove(event) {
        const drag = this.drag;
        if (!drag || event.pointerId !== drag.id) return;
        const dx = event.clientX - drag.x;
        if (!drag.moved) {
            if (Math.abs(dx) < DRAG_THRESHOLD) return;
            drag.moved = true;
            this.dragging = true;
            this.row.setPointerCapture?.(drag.id);
            this.host.classList.add('cb-slider--dragging');
            this.applySnap();
            this.schedule();
        }
        this.row.scrollTo({ left: drag.left - dx, behavior: 'instant' });
        if (this.gliding) this.hold();
    }

    dragEnd(event) {
        const drag = this.drag;
        if (!drag || event.pointerId !== drag.id) return;
        this.drag = null;
        if (!drag.moved) return;
        this.quietUntil = performance.now() + 300;
        this.dragging = false;
        if (this.row.hasPointerCapture?.(drag.id)) {
            this.row.releasePointerCapture(drag.id);
        }
        this.host.classList.remove('cb-slider--dragging');
        this.applySnap();
        if (this.gliding) {
            this.hold();
        } else {
            this.goTo(this.current());
        }
        this.schedule();
    }

    /** One frame of a continuous slider; rewinds once it reaches the end. */
    glide(now) {
        this.glideFrame = requestAnimationFrame(this.tick);
        const row = this.row;
        const max = row.scrollWidth - row.clientWidth;
        const last = this.lastTick;
        this.lastTick = now;
        if (!this.started) {
            // Backward starts from the last slide.
            this.started = true;
            if (this.direction < 0 && row.scrollLeft <= 1) {
                row.scrollTo({ left: max, behavior: 'instant' });
            }
            this.offset = row.scrollLeft;
            this.written = row.scrollLeft;
            return;
        }
        const start = this.direction > 0 ? 0 : max;
        if (this.rewindStart !== null) {
            const late = now - this.rewindStart > REWIND_MAX_MS;
            if (Math.abs(row.scrollLeft - start) > 1 && !late) return;
            if (late) row.scrollTo({ left: start, behavior: 'instant' });
            this.rewindStart = null;
            this.holdUntil = now + START_PAUSE_MS;
        }
        const halted = this.hovered && this.hoverFactor === 0;
        if (last === null || now < this.holdUntil || halted) {
            this.offset = row.scrollLeft;
            this.written = row.scrollLeft;
            return;
        }
        if (Math.abs(row.scrollLeft - this.written) > 1) {
            this.hold();
            return;
        }
        if (this.rewinding) {
            this.rewinding = false;
            row.scrollTo({ left: start, behavior: 'smooth' });
            this.rewindStart = now;
            return;
        }
        const atEnd = this.direction > 0 ? this.offset >= max - 1 : this.offset <= 1;
        if (atEnd) {
            this.rewinding = true;
            this.holdUntil = now + END_PAUSE_MS;
            return;
        }
        const factor = this.hovered ? this.hoverFactor : 1;
        const seconds = Math.min(now - last, 100) / 1000;
        const next = this.offset + this.direction * this.speed * factor * seconds;
        this.offset = Math.min(Math.max(next, 0), max);
        row.scrollTo({ left: this.offset, behavior: 'instant' });
        this.written = row.scrollLeft;
    }

    /** Autoplay and glide rewind at the end; never in builder or reduced. */
    schedule() {
        const editing = this.host.closest('[data-cb-preview]') !== null;
        const motion = !editing && this.active && !reducedMotion.matches
            && this.positions.length > 1;
        // Also catches slides added since: they snap until set free.
        this.setGliding(this.speed > 0 && motion);

        this.dragAllowed = this.config.drag === true && !editing && this.active
            && this.positions.length > 1;
        this.host.classList.toggle('cb-slider--draggable', this.dragAllowed);

        if (this.pauseButton) {
            this.pauseButton.hidden = !motion;
        }
        const shown = Array.from(this.controls.children).some((node) => !node.hidden);
        this.controls.hidden = !this.active || this.positions.length < 2 || !shown;

        const running = !this.userPaused && !document.hidden && !this.dragging;
        const run = this.autoplay > 0 && motion && running
            && !this.hovered && !this.focused;
        if (!run) {
            clearInterval(this.timer);
            this.timer = null;
        } else if (this.timer === null) {
            this.timer = setInterval(() => this.step(1, true), this.autoplay * 1000);
        }

        const glide = this.gliding && running && !this.keyboardFocus
            && this.visible;
        if (glide && this.glideFrame === null) {
            this.lastTick = null;
            this.glideFrame = requestAnimationFrame(this.tick);
        } else if (!glide && this.glideFrame !== null) {
            cancelAnimationFrame(this.glideFrame);
            this.glideFrame = null;
        }
    }

    destroy() {
        clearInterval(this.timer);
        if (this.frame !== null) cancelAnimationFrame(this.frame);
        if (this.glideFrame !== null) cancelAnimationFrame(this.glideFrame);
        this.observer.disconnect();
        this.viewport?.disconnect();
        this.dragging = false;
        this.setGliding(false);
        this.row.removeEventListener('scroll', this.onScroll);
        this.row.removeEventListener('pointerdown', this.onHand);
        this.row.removeEventListener('wheel', this.onHand);
        this.row.removeEventListener('pointerdown', this.onPointerDown);
        this.row.removeEventListener('pointermove', this.onPointerMove);
        this.row.removeEventListener('pointerup', this.onPointerUp);
        this.row.removeEventListener('pointercancel', this.onPointerUp);
        this.row.removeEventListener('dragstart', this.onNativeDrag);
        this.row.removeEventListener('click', this.onClick, true);
        this.host.removeEventListener('pointerenter', this.onEnter);
        this.host.removeEventListener('pointerleave', this.onLeave);
        this.host.removeEventListener('focusin', this.onFocusIn);
        this.host.removeEventListener('focusout', this.onFocusOut);
        document.removeEventListener('visibilitychange', this.onVisibility);
        reducedMotion.removeEventListener?.('change', this.onVisibility);
        this.toggleRow(false);
        this.markSlides([]);
        this.controls.remove();
        this.host.classList.remove(
            'cb-slider--enhanced',
            'cb-slider--draggable',
            'cb-slider--dragging',
        );
    }
}

const hosts = new Set();

/** Attaches, refreshes or detaches each host to match its attribute. */
function scan() {
    const seen = new Set();
    document.querySelectorAll('.cb-section, [data-cb-slider]').forEach((host) => {
        seen.add(host);
        const instance = instances.get(host);
        const raw = host.getAttribute('data-cb-slider');
        const row = trackOf(host);
        if (instance && instance.raw === raw && instance.row === row) {
            if (instance.signature !== instance.currentSignature()) {
                instance.refresh();
            }
            return;
        }
        if (instance) detach(host);
        if (raw !== null && row) {
            instances.set(host, new Slider(host));
            hosts.add(host);
        }
    });
    // Replaced by a hot reload, or no longer a slider.
    for (const host of hosts) {
        if (!seen.has(host)) detach(host);
    }
}

function detach(host) {
    instances.get(host)?.destroy();
    instances.delete(host);
    hosts.delete(host);
}

let pending = null;
function scheduleScan() {
    if (pending !== null) return;
    pending = requestAnimationFrame(() => {
        pending = null;
        scan();
    });
}

scan();
// The builder inserts and patches sections and blocks in place.
new MutationObserver(scheduleScan).observe(document.body, {
    subtree: true,
    childList: true,
    attributes: true,
    attributeFilter: ['class', 'data-cb-slider'],
});
