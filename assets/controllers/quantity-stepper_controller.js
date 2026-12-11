import { Controller } from '@hotwired/stimulus';

/*
 * Sélecteur de quantité 100 % client (fiche produit).
 * Le champ numérique porte `data-model="norender|quantity"` : Live lit sa valeur sur l'événement
 * `input` sans re-rendu, et l'envoie avec l'action `add`. Le serveur re-borne la valeur (clampQuantity).
 */
export default class extends Controller {
    static targets = ['input', 'decrement', 'increment'];

    connect() {
        this.#refresh();
    }

    decrement() {
        this.#set(this.#value() - 1);
    }

    increment() {
        this.#set(this.#value() + 1);
    }

    // Saisie clavier : on borne à la sortie du champ (change), sans gêner la frappe.
    normalize() {
        this.#set(this.#value());
    }

    #min() {
        return parseInt(this.inputTarget.min || '1', 10);
    }

    #max() {
        return parseInt(this.inputTarget.max || '99', 10);
    }

    #value() {
        const value = parseInt(this.inputTarget.value, 10);
        return Number.isNaN(value) ? this.#min() : value;
    }

    #set(value) {
        const bounded = Math.max(this.#min(), Math.min(value, this.#max()));
        this.inputTarget.value = String(bounded);
        // Notifie Live (data-model) sans appel serveur.
        this.inputTarget.dispatchEvent(new Event('input', { bubbles: true }));
        this.#refresh();
    }

    #refresh() {
        const value = this.#value();
        this.decrementTarget.disabled = value <= this.#min();
        this.incrementTarget.disabled = value >= this.#max();
    }
}
