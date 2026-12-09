self.addEventListener('push', function(event) {
  if (!event.data) return;

  let data;
  try {
    data = event.data.json();
  } catch {
    data = { title: 'POP Perote', body: event.data.text() };
  }

  const options = {
    body: data.body || '',
    icon: '/images/logopop.png',
    badge: '/images/logopop.png',
    data: data.data || {},
    vibrate: [200, 100, 200],
    // Una notificación por tipo: no se apilan avisos repetidos.
    tag: (data.data && data.data.tag) || undefined,
    renotify: !!(data.data && data.data.tag),
  };

  event.waitUntil(
    self.registration.showNotification(data.title || 'POP Perote', options)
  );
});

self.addEventListener('notificationclick', function(event) {
  event.notification.close();
  const data = event.notification.data || {};
  const target = new URL(data.url || '/', self.location.origin).href;
  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function(lista) {
      for (const c of lista) {
        if (c.url.startsWith(self.location.origin) && 'focus' in c) {
          if ('navigate' in c) c.navigate(target);
          return c.focus();
        }
      }
      return clients.openWindow(target);
    })
  );
});
