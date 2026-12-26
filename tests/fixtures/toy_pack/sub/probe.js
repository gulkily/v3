// Tries everything a toy must not reach. tests/browser/toys.mjs reads window.probe.
window.probe = {};
Object.entries({
  localStorage: () => localStorage.length,
  cookie: () => document.cookie || Promise.reject(new Error('empty')),
  parentDocument: () => parent.document.title,
  indexedDB: () => { indexedDB.open('probe'); return 'opened'; },
  caches: () => caches.keys(),
  serviceWorker: () => navigator.serviceWorker.getRegistrations(),
  topNavigation: () => { top.location.href = '/toys/hijacked/'; return new Promise((done, fail) => setTimeout(() => fail(new Error('ignored')), 500)); },
  popup: () => window.open('/') || Promise.reject(new Error('blocked')),
}).forEach(async ([name, reach]) => {
  let result;
  try { result = 'reached: ' + String(await reach()); } catch (error) { result = 'blocked'; }
  window.probe[name] = result;
  const item = document.createElement('li');
  item.textContent = name + ' ' + result;
  document.getElementById('results').append(item);
});
