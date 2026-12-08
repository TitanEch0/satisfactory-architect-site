/// <reference types="@sveltejs/kit" />
/// <reference no-default-lib="true"/>
/// <reference lib="esnext" />
/// <reference lib="webworker" />
// example.com: installable app (PWA) and offline editor.
//  - the app shell (build output + small static files) is cached on install
//  - item/building icons (/img/) are cached the first time they are shown
//  - pages: network first, offline the cached shell (the editor keeps its work in the browser anyway)
//  - /api/* and the collaboration server are never cached
import { build, files, version } from "$service-worker";

const sw = self as unknown as ServiceWorkerGlobalScope;
const SHELL = `shell-${version}`;
const ICONS = "icons-v1";
const PRECACHE = [...build, ...files.filter((f) => !f.startsWith("/img/")), "/"];

sw.addEventListener("install", (event) => {
	event.waitUntil(
		caches.open(SHELL).then((cache) => cache.addAll(PRECACHE)).then(() => sw.skipWaiting()),
	);
});

sw.addEventListener("activate", (event) => {
	event.waitUntil(
		caches.keys()
			.then((keys) => Promise.all(keys.filter((k) => k !== SHELL && k !== ICONS).map((k) => caches.delete(k))))
			.then(() => sw.clients.claim()),
	);
});

sw.addEventListener("fetch", (event) => {
	const req = event.request;
	if (req.method !== "GET") return;
	const url = new URL(req.url);
	if (url.origin !== sw.location.origin || url.pathname.startsWith("/api/")) return;

	// icons: cache first
	if (url.pathname.startsWith("/img/")) {
		event.respondWith(
			caches.open(ICONS).then(async (cache) => {
				const hit = await cache.match(req);
				if (hit) return hit;
				const res = await fetch(req);
				if (res.ok) cache.put(req, res.clone());
				return res;
			}),
		);
		return;
	}

	// page loads: network first, offline the app shell
	if (req.mode === "navigate") {
		event.respondWith(
			fetch(req).catch(async () => (await caches.match("/", { cacheName: SHELL })) ?? Response.error()),
		);
		return;
	}

	// build files and static files: from the cache when there
	if (PRECACHE.includes(url.pathname)) {
		event.respondWith(caches.match(req, { cacheName: SHELL }).then((hit) => hit ?? fetch(req)));
	}
});

// example.com: push notifications. The push carries no data – the worker asks the site what is new (with the login
// cookie) and shows the newest unread notification; a click opens the matching page.
sw.addEventListener("push", (event) => {
	event.waitUntil(
		(async () => {
			let title = "Satisfactory Architect";
			let body = "";
			let url = "/benachrichtigungen";
			let tag = "sa-notification";
			try {
				const res = await fetch("/api/push/latest", { credentials: "same-origin", headers: { Accept: "application/json" } });
				const data = await res.json();
				if (data?.notification) {
					title = data.notification.title;
					body = data.notification.body;
					url = data.notification.url;
					tag = `sa-${data.notification.id}`;
				} else {
					return; // nothing unread (already seen on another device)
				}
			} catch {
				body = "";
			}
			await sw.registration.showNotification(title, { body, tag, icon: "/icon-192.png", badge: "/icon-192.png", data: { url } });
		})(),
	);
});

sw.addEventListener("notificationclick", (event) => {
	event.notification.close();
	const url = (event.notification.data?.url as string) || "/benachrichtigungen";
	event.waitUntil(
		(async () => {
			const all = await sw.clients.matchAll({ type: "window", includeUncontrolled: true });
			for (const c of all) {
				if (new URL(c.url).origin === sw.location.origin && "focus" in c) {
					await (c as WindowClient).navigate(url).catch(() => null);
					return (c as WindowClient).focus();
				}
			}
			return sw.clients.openWindow(url);
		})(),
	);
});
