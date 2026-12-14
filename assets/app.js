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

// On a narrow screen, the rail folds its navigation behind a "Menu" button. Without JavaScript, it stays open.
const sidebar = document.querySelector('.sidebar');
const toggle = sidebar?.querySelector('.sidebar__toggle');

if (sidebar && toggle) {
    document.documentElement.classList.add('has-menu-toggle');
    toggle.addEventListener('click', () => {
        toggle.setAttribute('aria-expanded', String(sidebar.classList.toggle('is-open')));
    });
}

// After a submission with errors, move the focus to the summary of the errors, or to the field when only one is wrong.
document.querySelector('.form-summary, form [aria-invalid="true"]')?.focus();
