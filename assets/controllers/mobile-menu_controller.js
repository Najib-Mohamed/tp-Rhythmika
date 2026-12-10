import { Controller } from '@hotwired/stimulus';

/*
 * Menu hamburger repliable de l'en-tête (mobile) :
 * <header data-controller="mobile-menu"> avec les cibles button, icon et menu.
 */
export default class extends Controller {
    static targets = ['button', 'icon', 'menu'];

    connect() {
        this.close();
    }

    toggle() {
        this.isOpen ? this.close() : this.open();
    }

    open() {
        this.menuTarget.classList.remove('hidden');
        this.buttonTarget.setAttribute('aria-expanded', 'true');
        this.buttonTarget.setAttribute('aria-label', 'Fermer le menu de navigation');
        this.iconTarget.textContent = 'close';
    }

    close() {
        this.menuTarget.classList.add('hidden');
        this.buttonTarget.setAttribute('aria-expanded', 'false');
        this.buttonTarget.setAttribute('aria-label', 'Ouvrir le menu de navigation');
        this.iconTarget.textContent = 'menu';
    }

    // Échap referme le menu et rend le focus au bouton.
    closeOnEscape(event) {
        if (this.isOpen && event.key === 'Escape') {
            this.close();
            this.buttonTarget.focus();
        }
    }

    get isOpen() {
        return this.buttonTarget.getAttribute('aria-expanded') === 'true';
    }
}
