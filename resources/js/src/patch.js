import { contentRoot, findAttr } from './dom.js';
import { handleEvents } from './events.js';
import { hydrateBoundFields } from './hydrate.js';
import { mountRippleRoots } from './listeners.js';
import { handleRedirect } from './navigate.js';
import { bindPolls } from './poll.js';

/** Children as the server counts them: it does not see HTML comments. */
function childrenOf(node) {
  return Array.from(node.childNodes).filter((child) => child.nodeType !== Node.COMMENT_NODE);
}

function nodeAt(root, path) {
  if (path === '' || path == null) return root;
  let node = root;
  for (const seg of String(path).split('.')) {
    const i = parseInt(seg, 10);
    node = node && childrenOf(node)[i];
    if (!node) return null;
  }
  return node;
}

/**
 * Take the child at `from` out of the list and put it back so it ends at index `to`.
 * A node that is moved loses focus, so give it back to the control the user was typing in.
 */
function moveChild(parent, from, to, active) {
  const kids = childrenOf(parent);
  const [node] = kids.splice(from, 1);
  if (!node) return;

  const hadFocus = active && node.contains(active);
  const selection = hadFocus ? selectionOf(active) : null;

  parent.insertBefore(node, kids[to] ?? null);

  if (hadFocus && document.activeElement !== active) focusAgain(active, selection);
}

function selectionOf(el) {
  return el.selectionStart != null ? { start: el.selectionStart, end: el.selectionEnd } : null;
}

function focusAgain(el, selection) {
  el.focus({ preventScroll: true });
  if (selection) el.setSelectionRange(selection.start, selection.end);
}

/** Read the markup of one node. A shape inside an svg is only drawn when it is read as part of an svg. */
function parseNode(html, parent) {
  const tmp = document.createElement('template');
  const isInside = (name) => parent?.namespaceURI?.endsWith(name);
  const wrap = parent?.localName === 'foreignObject' ? '' : isInside('/svg') ? 'svg' : isInside('/MathML') ? 'math' : '';

  tmp.innerHTML = wrap ? `<${wrap}>${html}</${wrap}>` : html;
  return (wrap ? tmp.content.firstChild : tmp.content).firstChild;
}

/** Put new markup in place of a node, and keep the control the user is typing in as it is. */
function replaceNode(node, html, active) {
  const next = parseNode(html, node.parentNode) || document.createTextNode('');
  const bound = active && node.contains(active) ? findAttr(active, 'ripple:bind') : null;
  const selection = bound ? selectionOf(active) : null;

  node.replaceWith(next);
  if (!bound || next.nodeType !== Node.ELEMENT_NODE) return;

  const control = [next, ...next.querySelectorAll(active.tagName)].find(
    (el) => el.tagName === active.tagName && el.type === active.type && el.getAttribute(bound.name) === bound.value,
  );
  if (!control || control.type === 'file' || control.type === 'radio') return;

  if (control.type === 'checkbox') control.checked = active.checked;
  else control.value = active.value;
  focusAgain(control, selection);
}

export function applyPatches(mount, patches) {
  const root = contentRoot(mount);
  const active = document.activeElement;

  for (const p of patches || []) {
    const target = nodeAt(root, p.p);
    switch (p.o) {
      case 't':
        if (target) target.textContent = p.v ?? '';
        break;
      case 'u':
        if (target && target.nodeType === 1 && p.a) {
          for (const [k, v] of Object.entries(p.a)) {
            if (
              target === active &&
              (k === 'value' || k === 'checked') &&
              (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.tagName === 'SELECT')
            ) {
              continue;
            }
            if (v === null || v === false) target.removeAttribute(k);
            else target.setAttribute(k, v === true ? '' : String(v));
          }
        }
        break;
      case 'r':
        if (target && p.h != null) replaceNode(target, p.h, active);
        break;
      case 'x':
        if (target) target.remove();
        break;
      case 'm':
        if (target && Number.isInteger(p.f) && Number.isInteger(p.x)) moveChild(target, p.f, p.x, active);
        break;
      case 'i':
        if (target && p.h != null) {
          const child = parseNode(p.h, target);
          if (child) target.insertBefore(child, childrenOf(target)[p.x] ?? null);
        }
        break;
      default:
        break;
    }
  }
}

export function applyResponse(root, data, callAction) {
  if (handleRedirect(data.rd)) {
    return;
  }

  if (data.h && root.hasAttribute('data-ripple-lazy')) {
    root.removeAttribute('data-ripple-lazy');
    const wrap = document.createElement('div');
    wrap.innerHTML = data.h;
    while (wrap.firstChild) root.appendChild(wrap.firstChild);
  }

  applyPatches(root, data.d);
  // A patch may have inserted or replaced [ripple:poll] elements; already-bound ones are skipped.
  bindPolls(root);
  mountRippleRoots(root);
  if (data.s) root.setAttribute('data-ripple-state', JSON.stringify(data.s));
  if (data.f) root.setAttribute('data-ripple-f', data.f);
  if (data.x) root.setAttribute('data-ripple-x', data.x);
  if (data.b) root.setAttribute('data-ripple-b', data.b);

  if (data.e && typeof data.e === 'object' && Object.keys(data.e).length) {
    root.setAttribute('data-ripple-er', JSON.stringify(data.e));
  } else {
    root.removeAttribute('data-ripple-er');
  }

  if (data.qs && typeof data.qs === 'object') {
    const url = new URL(window.location.href);
    for (const [k, v] of Object.entries(data.qs)) {
      if (v == null || v === '') url.searchParams.delete(k);
      else url.searchParams.set(k, String(v));
    }
    const qs = url.searchParams.toString();
    history.replaceState({}, '', url.pathname + (qs ? '?' + qs : '') + url.hash);
  }

  handleEvents(root, data, callAction);
  hydrateBoundFields(root);
}
