/*
 * The main JavaScript file of the app.
 *
 * The importmap() Twig function of base.html.twig includes this file in the page.
 */
import './stimulus_bootstrap.js';
import './styles/tokens.css';
import './styles/base.css';
import './styles/shell.css';
import './styles/components.css';
import './styles/app.css';

// After a submission with errors, move the focus to the summary of the errors, or to the field when only one is wrong.
document.querySelector('.form-summary, form [aria-invalid="true"]')?.focus();

// The service worker shows the offline page when the network is down. It caches nothing else (ADR 0025).
navigator.serviceWorker?.register('/sw.js');
