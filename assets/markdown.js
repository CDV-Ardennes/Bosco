import { Marked } from 'marked';
import DOMPurify from 'dompurify';

/*
 * Renders the answers of the chatbot (ADR 0024). The Markdown comes from the model, which reads text written by
 * anonymous visitors: it is untrusted, so the HTML goes through DOMPurify, with no image and no form.
 */
const marked = new Marked({ gfm: true, breaks: true, async: false });

DOMPurify.addHook('afterSanitizeAttributes', (node) => {
    if (node.tagName === 'A') {
        node.setAttribute('target', '_blank');
        node.setAttribute('rel', 'noopener noreferrer');
    }
});

export function renderMarkdown(element, markdown) {
    element.innerHTML = DOMPurify.sanitize(marked.parse(markdown), {
        FORBID_TAGS: ['img', 'style', 'form', 'input', 'button', 'picture', 'source', 'video', 'audio', 'iframe'],
    });
}
