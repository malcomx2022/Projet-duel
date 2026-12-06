// Chargé par le service worker de la PWA (workbox.importScripts dans vite.config.ts).
// Charge attendue du serveur : { "title": "…", "body": "…", "url": "/" }.
self.addEventListener('push', (event) => {
  let data = {}
  try {
    data = event.data.json() || {}
  } catch {
    // Charge absente ou illisible : la notification part quand même, au nom du jeu.
  }
  event.waitUntil(
    self.registration.showNotification(data.title || 'Duel Bénin', {
      body: data.body || '',
      icon: '/icons/icon-192.png',
      data: { url: data.url || '/' },
    }),
  )
})

self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  // Jamais hors du jeu : une adresse d'une autre origine retombe sur l'accueil.
  let url = self.location.origin + '/'
  try {
    const target = new URL(event.notification.data.url, self.location.origin)
    if (target.origin === self.location.origin) url = target.href
  } catch {
    // Adresse illisible : l'accueil.
  }
  event.waitUntil(
    self.clients
      .matchAll({ type: 'window', includeUncontrolled: true })
      .then((windows) => {
        if (!windows.length) return self.clients.openWindow(url)
        // Fenêtre déjà ouverte : on l'amène devant et on l'envoie vers l'adresse de la notification.
        return windows[0].focus().then((client) => (client && 'navigate' in client ? client.navigate(url) : client))
      }),
  )
})
