// Self-contained for isolated-world execution and the network-denied simulator.
export function step(kind, deadline, target) {
  if (Date.now() >= deadline || document.hidden || location.href !== target || !target.startsWith('https://')
      || document.querySelector('form, input, textarea, select, iframe, object, embed, [contenteditable], [role=textbox], [autocomplete], [data-private]')) return null;
  if (document.designMode === 'on' || document.activeElement?.isContentEditable) return null;
  if (kind === 'read_page') return document.querySelectorAll('tbody tr').length;
  if (kind === 'scroll') {
    window.scrollBy({top: 120, behavior: 'instant'});
    return true;
  }
  return null;
}

export class Grant {
  #binding;
  #control = false;
  #ended = false;

  stop() {
    this.#binding = undefined;
    this.#ended = true;
  }

  allow({id, url, active, windowId}, documentId, now, target) {
    if (this.#ended || this.#binding || !active || !Number.isInteger(id) || !documentId
        || url !== target || !target.startsWith('https://')) return this.stop();
    this.#binding = {id, url, windowId, documentId, deadline: now + 30000};
  }

  check(tab, kind, now) {
    const b = this.#binding;
    if (!b || now >= b.deadline || !tab?.active || tab.id !== b.id || tab.windowId !== b.windowId
        || tab.url !== b.url || tab.pendingUrl || tab.status !== 'complete') return this.stop();
    if (kind === 'control') this.#control = true;
    if (kind !== 'read_page' && kind !== 'control' && !(kind === 'scroll' && this.#control)) return this.stop();
    return {target: {tabId: b.id, documentIds: [b.documentId]}, deadline: b.deadline};
  }
}
