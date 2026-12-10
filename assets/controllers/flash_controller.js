import { Controller } from '@hotwired/stimulus';

/*
 * Message flash (toast) : bouton de fermeture et disparition automatique après `delay` ms
 * (0 = pas de disparition automatique, utilisé pour les erreurs).
 */
export default class extends Controller {
    static values = { delay: { type: Number, default: 0 } };

    connect() {
        if (this.delayValue > 0) {
            this.timer = setTimeout(() => this.dismiss(), this.delayValue);
        }
    }

    disconnect() {
        clearTimeout(this.timer);
    }

    dismiss() {
        this.element.remove();
    }
}
