import { createApp } from 'vue';
import DemoForm from './components/DemoForm.vue';
import PricingSection from './components/PricingSection.vue';
import './style.css';

// The page itself is static HTML (readable without JavaScript and by search engines); only the
// pricing and the demo form are interactive.
const islands = { 'pricing-app': PricingSection, 'demo-app': DemoForm };

for (const [id, component] of Object.entries(islands)) {
    const element = document.getElementById(id);

    if (element) {
        createApp(component).mount(element);
    }
}

document.getElementById('year')!.textContent = String(new Date().getFullYear());

const privacyUrl = import.meta.env.VITE_PRIVACY_URL ?? '';
const privacyLink = document.getElementById('privacy-link');

if (privacyUrl && privacyLink) {
    privacyLink.querySelector('a')!.setAttribute('href', privacyUrl);
    privacyLink.hidden = false;
}
