import { describe, it, expect, vi } from 'vitest';
import Controller from '../controllers/cb-gallery_controller.js';

/**
 * The gallery slider's arrows: each moves the track by one tile and its gap,
 * so a one-column gallery advances one picture per click. jsdom has no
 * layout, so widths are stubbed.
 */

function mount({ trackWidth, tileWidth, gap }) {
    document.body.innerHTML = `
        <div class="cb-kit-gallery cb-kit-gallery--slider">
            <button id="prev"></button>
            <div id="track" style="column-gap:${gap}px">
                <figure class="cb-kit-gallery__item"></figure>
                <figure class="cb-kit-gallery__item"></figure>
                <figure class="cb-kit-gallery__item"></figure>
            </div>
            <button id="next"></button>
        </div>`;
    const track = document.getElementById('track');
    for (const tile of track.children) {
        tile.getBoundingClientRect = () => ({ width: tileWidth });
    }
    Object.defineProperty(track, 'clientWidth', { value: trackWidth });
    track.scrollBy = vi.fn();

    const controller = new Controller();
    const prop = (name, value) => Object.defineProperty(controller, name, { value });
    prop('hasTrackTarget', true);
    prop('trackTarget', track);
    prop('hasPrevTarget', true);
    prop('prevTarget', document.getElementById('prev'));
    prop('hasNextTarget', true);
    prop('nextTarget', document.getElementById('next'));

    return { controller, track };
}

describe('cb-gallery arrows', () => {
    it('move one picture and its gap when one column fills the view', () => {
        const { controller, track } = mount({ trackWidth: 800, tileWidth: 800, gap: 16 });

        controller.next();
        expect(track.scrollBy).toHaveBeenLastCalledWith({ left: 816, behavior: 'smooth' });
        controller.prev();
        expect(track.scrollBy).toHaveBeenLastCalledWith({ left: -816, behavior: 'smooth' });
    });

    it('move one tile, not one view, when several share it', () => {
        const { controller, track } = mount({ trackWidth: 800, tileWidth: 256, gap: 16 });

        controller.next();
        expect(track.scrollBy).toHaveBeenLastCalledWith({ left: 272, behavior: 'smooth' });
    });
});
