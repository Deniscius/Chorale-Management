// L'hébergement gratuit endort le service. Pendant son réveil, on montre notre écran d'ouverture.
const OPENING = '/ouverture.html';
const CACHE = 'chorale-ouverture-1';
const PATIENCE = 4000;

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.add(new Request(OPENING, { cache: 'reload' }))).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys()
        .then((names) => Promise.all(names.filter((name) => name.startsWith('chorale-ouverture-') && name !== CACHE).map((name) => caches.delete(name))))
        .then(() => self.clients.claim()));
});

const isOurs = (response) => response.type === 'opaqueredirect' || response.headers.has('X-Chorale');
const isWaking = (response) => !isOurs(response) && (response.ok || [502, 503, 504].includes(response.status))
    && (response.status !== 200 || (response.headers.get('Content-Type') || '').includes('text/html'));

const isAwake = () => Promise.race([
    fetch('/up', { cache: 'no-store' }).then((response) => response.ok && response.headers.has('X-Chorale'), () => false),
    new Promise((resolve) => { setTimeout(() => resolve(false), PATIENCE); }),
]);

async function open(request) {
    const answer = fetch(request);
    answer.catch(() => {});
    const quick = await Promise.race([
        answer.then((response) => ({ response }), (error) => ({ error })),
        new Promise((resolve) => { setTimeout(() => resolve(null), PATIENCE); }),
    ]);
    if (quick?.response && !isWaking(quick.response)) return quick.response;
    if (quick?.error && !self.navigator.onLine) throw quick.error;
    // Une page longue à préparer n'est pas un service endormi : on continue de l'attendre.
    if (!quick && await isAwake()) return answer;
    return (await caches.match(OPENING)) || quick?.response || answer;
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.mode === 'navigate' && request.method === 'GET' && new URL(request.url).pathname !== OPENING) {
        event.respondWith(open(request));
    }
});

self.addEventListener('push', (event) => {
    let data = {};
    try { data = event.data?.json() || {}; } catch (_) {}
    const path = typeof data.url === 'string' && data.url.startsWith('/') ? data.url : '/dashboard';
    event.waitUntil(self.registration.showNotification(data.title || 'Nouvelle information', {
        body: data.body || 'Ouvrez votre espace pour consulter cette information.',
        icon: data.icon || '/brand-icon.svg', badge: '/brand-icon.svg',
        tag: data.tag || 'chorale-notification', renotify: true,
        data: { url: path },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL(event.notification.data?.url || '/dashboard', self.location.origin).href;
    event.waitUntil(clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
        const existing = windows.find((client) => client.url.startsWith(self.location.origin));
        if (existing) { existing.navigate(target); return existing.focus(); }
        return clients.openWindow(target);
    }));
});
