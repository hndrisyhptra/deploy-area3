import './bootstrap';

import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import closingCaseModal from './closing-case-modal';
import pt3ClosingDocument from './pt3-closing-document';
import { pwaInstall, registerServiceWorker } from './pwa';
import { initPush, pushToggle } from './push';

registerServiceWorker();
initPush();

Alpine.plugin(collapse);
Alpine.data('pwaInstall', pwaInstall);
Alpine.data('pushToggle', pushToggle);
Alpine.data('closingCaseModal', closingCaseModal);
Alpine.data('pt3ClosingDocument', pt3ClosingDocument);

Alpine.data('projectTimeline', () => ({
    setExpanded(entry, expanded) {
        entry.querySelector('[data-timeline-body]').classList.toggle('hidden', !expanded);
        entry.querySelector('[data-timeline-chevron]').classList.toggle('rotate-180', expanded);
        entry.querySelector('[data-timeline-toggle]').setAttribute('aria-expanded', expanded);
    },

    toggleEvent(index) {
        const entry = this.$root.querySelector(`[data-timeline-event="${index}"]`);
        this.setExpanded(entry, entry.querySelector('[data-timeline-body]').classList.contains('hidden'));
    },

    toggleAllEvents(expanded) {
        this.$root.querySelectorAll('[data-timeline-event]').forEach(entry => this.setExpanded(entry, expanded));
    },

    jumpToEvent(index) {
        const entry = this.$root.querySelector(`[data-timeline-event="${index}"]`);
        this.setExpanded(entry, true);
        entry.scrollIntoView({ behavior: 'smooth', block: 'center' });
        entry.classList.add('ring-2', 'ring-gray-400', 'rounded-lg');
        setTimeout(() => entry.classList.remove('ring-2', 'ring-gray-400', 'rounded-lg'), 1500);
    },
}));

window.Alpine = Alpine;
Alpine.start();

window.addEventListener('pageshow', function (event) {
    if (event.persisted) {
        window.location.reload();
    }
});
