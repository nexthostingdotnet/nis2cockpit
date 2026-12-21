// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
// Eigene, schlichte Symbole (24 × 24, currentColor) für die Navigation.

function svg(pfad: string): string {
	return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="currentColor" fill-rule="evenodd" d="${pfad}"/></svg>`
}

export const ICONS = {
	uebersicht: svg('M3 3h8v8H3zm2 2v4h4V5zm8-2h8v5h-8zm2 2v1h4V5zm-2 5h8v11h-8zm2 2v7h4v-7zM3 13h8v8H3zm2 2v4h4v-4z'),
	vorfall: svg('M12 2a10 10 0 1 1 0 20a10 10 0 1 1 0-20zm0 2a8 8 0 1 0 0 16a8 8 0 1 0 0-16zm-1 3h2v4.6l3.5 2.1-1 1.7L11 12.7z'),
	massnahmen: svg('M3 4h4v4H3zm2 1.5v1h0zM9 5h12v2H9zM3 10h4v4H3zm6 1h12v2H9zM3 16h4v4H3zm6 1h12v2H9z'),
	register: svg('M4 3h16a1 1 0 0 1 1 1v4a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zm1 2v2h14V5zm-1 5h16a1 1 0 0 1 1 1v2a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-2a1 1 0 0 1 1-1zm1 2h14v0H5zm-1 3h16a1 1 0 0 1 1 1v4a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-4a1 1 0 0 1 1-1zm1 2v2h14v-2z'),
	handbuch: svg('M6 2h12a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm0 2v16h2V4zm4 0v16h8V4zm2 3h4v2h-4z'),
	bericht: svg('M4 20h16v2H4zM5 11h3v7H5zm5.5-6h3v13h-3zM16 8h3v10h-3z'),
	oesterreich: svg('M4 2h2v20H4zm3 1h13v5H7zm0 6h13v5H7zm2 2v1h9v-1z'),
	einrichtung: svg('M12 2l9 4v2H3V6zm-7 8h2v8H5zm4 0h2v8H9zm4 0h2v8h-2zm4 0h2v8h-2zM3 20h18v2H3z'),
	protokoll: svg('M13 3a9 9 0 1 1-8.5 6h2.2A7 7 0 1 0 13 5V3zM3 3l4 4-4 1zm9 4h2v5l3 2-1 1.6-4-2.6z'),
	warnungen: svg('M12 2L1 21h22zm0 3.9L19.5 19h-15zM11 10h2v5h-2zm0 6h2v2h-2z'),
	datenpanne: svg('M12 2l8 3v6c0 5.2-3.4 9.6-8 11-4.6-1.4-8-5.8-8-11V5zm0 2.1L6 6.4V11c0 4 2.5 7.4 6 8.8 3.5-1.4 6-4.8 6-8.8V6.4zM11 7h2v6h-2zm0 7h2v2h-2z'),
}
