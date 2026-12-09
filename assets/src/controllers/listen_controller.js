import { Controller } from '@hotwired/stimulus';

/*
 * Listen in the visitor's language.
 *
 * tracks: { "en": [{line: "01b", src: "/guide/…/01b-….mp3", seconds: 9.2}, …], "es": […] }
 * The picker (target "language", a <select>) chooses the language; it starts at the one the visitor last
 * chose, else the browser's, else the first. Elements marked data-cicerone-lang="es" are shown only in that
 * language (a translated line under its original). "Listen" plays the whole set line after line; a line's own
 * button (data-cicerone-line-param="06c") plays just that line. The playing line's target gets .is-playing.
 */
export default class extends Controller {
    static targets = ['language', 'line', 'play', 'status'];
    static values = {
        tracks: Object,
        language: String,
        storageKey: { type: String, default: 'cicerone.language' },
    };

    connect() {
        this.audio = new Audio();
        this.audio.preload = 'none';
        this.queue = [];
        this.audio.addEventListener('ended', () => this.next());
        const languages = Object.keys(this.tracksValue);
        const stored = window.localStorage?.getItem(this.storageKeyValue);
        const browser = (navigator.language || 'en').slice(0, 2);
        this.languageValue = [this.languageValue, stored, browser].find((l) => l && languages.includes(l)) || languages[0] || 'en';
    }

    disconnect() {
        this.stop();
    }

    languageValueChanged(language) {
        if (this.hasLanguageTarget && this.languageTarget.value !== language) {
            this.languageTarget.value = language;
        }
        this.element.querySelectorAll('[data-cicerone-lang]').forEach((el) => {
            el.hidden = el.dataset.ciceroneLang !== language;
        });
        this.stop();
    }

    choose(event) {
        this.languageValue = event.target.value;
        window.localStorage?.setItem(this.storageKeyValue, this.languageValue);
    }

    playAll() {
        if (!this.audio.paused) {
            this.stop();
            return;
        }
        this.start([...(this.tracksValue[this.languageValue] || [])]);
    }

    playLine({ params: { line } }) {
        const track = (this.tracksValue[this.languageValue] || []).find((t) => t.line === String(line));
        if (track) {
            this.start([track]);
        }
    }

    stop() {
        this.queue = [];
        if (this.audio) {
            this.audio.pause();
        }
        this.mark(null);
    }

    start(tracks) {
        this.stop();
        this.queue = tracks;
        this.next();
    }

    next() {
        const track = this.queue.shift();
        if (!track) {
            this.mark(null);
            return;
        }
        this.mark(track.line);
        this.audio.src = track.src;
        this.audio.play().catch(() => this.mark(null));
    }

    mark(line) {
        this.lineTargets.forEach((el) => el.classList.toggle('is-playing', el.dataset.line === line));
        this.playTargets.forEach((el) => el.classList.toggle('is-playing', null !== line));
        if (this.hasStatusTarget) {
            this.statusTarget.textContent = line ?? '';
        }
    }
}
