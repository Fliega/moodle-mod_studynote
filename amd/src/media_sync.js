// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Reads and sets the position of videos and audio files on the page.
 *
 * @module     mod_studynote/media_sync
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const MEDIA = '.video-js, video, audio';
const ANCHOR = /studynote-t=(\d+)(?:,(\d+))?/;

/** @var {Element|null} The player that was used last. */
let lastPlayed = null;

/**
 * Players in the content of the page. The player of Video.js counts once, not again with the video inside of it.
 *
 * @returns {Element[]}
 */
const findPlayers = () => [...document.querySelectorAll('#region-main .video-js, #region-main video, #region-main audio')]
    .filter(node => !node.parentElement.closest('.video-js'));

/**
 * Whether the page has a player.
 *
 * @returns {boolean}
 */
export const hasMedia = () => findPlayers().length > 0;

/**
 * Something with currentTime for a player.
 *
 * @param {Element} node
 * @returns {Promise<object>} get and set, both in seconds
 */
const open = async(node) => {
    // Also videos of other services, such as YouTube, have a position in Video.js.
    if (node.classList.contains('video-js')) {
        const videojs = await import('media_videojs/video-lazy');
        const player = (videojs.default ?? videojs).getPlayer(node.id.replace(/_html5_api$/, ''));
        if (player) {
            return {
                get: () => player.currentTime(),
                set: (time) => player.ready(() => {
                    player.currentTime(time);
                    // Some players forget a position that was set before the file was loaded.
                    if (player.readyState() < 1) {
                        player.one('loadedmetadata', () => player.currentTime(time));
                        player.load();
                    }
                }),
            };
        }
    }
    const media = node.matches('video, audio') ? node : node.querySelector('video, audio');
    return {
        get: () => media?.currentTime ?? 0,
        set: (time) => {
            if (!media) {
                return;
            }
            if (media.readyState < 1) {
                media.addEventListener('loadedmetadata', () => {
                    media.currentTime = time;
                }, {once: true});
                media.load();
            } else {
                media.currentTime = time;
            }
        },
    };
};

/**
 * Position of the player that was used last.
 *
 * @returns {Promise<{seconds: number, index: number}|null>} Null if there is no player
 */
export const getPosition = async() => {
    const players = findPlayers();
    if (!players.length) {
        return null;
    }
    const index = Math.max(0, players.findIndex(player => player === lastPlayed || player.contains(lastPlayed)));
    const player = await open(players[index]);
    return {seconds: Math.floor(player.get() || 0), index};
};

/**
 * Anchor for a position.
 *
 * @param {{seconds: number, index: number}} position
 * @returns {string}
 */
export const toAnchor = ({seconds, index}) => `#studynote-t=${seconds}${index ? `,${index}` : ''}`;

/**
 * A position as text, such as 04:12 or 1:04:12.
 *
 * @param {number} seconds
 * @returns {string}
 */
export const toLabel = (seconds) => {
    const pad = (number) => String(number).padStart(2, '0');
    const short = `${pad(Math.floor(seconds / 60) % 60)}:${pad(seconds % 60)}`;
    return seconds >= 3600 ? `${Math.floor(seconds / 3600)}:${short}` : short;
};

/**
 * Goes to the position in an address.
 *
 * @param {string} hash
 * @returns {Promise<boolean>} Whether there was a position and a player
 */
export const seek = async(hash) => {
    const match = hash.match(ANCHOR);
    const players = match ? findPlayers() : [];
    const node = players[Number(match?.[2] ?? 0)];
    if (!node) {
        return false;
    }
    const player = await open(node);
    player.set(Number(match[1]));
    node.scrollIntoView({block: 'center'});
    return true;
};

/**
 * Whether two addresses show the same page.
 *
 * @param {URL} a
 * @param {URL} b
 * @returns {boolean}
 */
const isSamePage = (a, b) => a.origin === b.origin && a.pathname === b.pathname
    && a.searchParams.get('id') === b.searchParams.get('id')
    && (a.searchParams.get('chapterid') ?? b.searchParams.get('chapterid')) === b.searchParams.get('chapterid');

/**
 * Starts listening to players and time stamps.
 */
export const init = () => {
    document.addEventListener('play', e => {
        lastPlayed = e.target.closest(MEDIA);
    }, true);
    document.addEventListener('click', e => {
        const link = e.target.closest('a[href*="#studynote-t="]');
        if (!link || !isSamePage(new URL(link.href), new URL(window.location.href)) || !hasMedia()) {
            return;
        }
        e.preventDefault();
        seek(new URL(link.href).hash).catch(window.console.error);
    });
    // Video.js replaces the video while the page loads, so wait for the end of that.
    const start = () => seek(window.location.hash).catch(window.console.error);
    if (ANCHOR.test(window.location.hash)) {
        if (document.readyState === 'complete') {
            setTimeout(start, 500);
        } else {
            window.addEventListener('load', () => setTimeout(start, 500), {once: true});
        }
    }
};
