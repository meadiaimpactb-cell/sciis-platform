/**
 * Shared line icons (24×24, stroke) for the v5 components: stat cards, section heads, empty states, alerts.
 * Pass a key (`icon="clock"`) or a raw path string to the components that take an `icon` prop.
 */
export const UI_ICONS = {
  inbox: 'M4 13l2.5-7.5A2 2 0 018.4 4h7.2a2 2 0 011.9 1.5L20 13M4 13v5a2 2 0 002 2h12a2 2 0 002-2v-5M4 13h4l1.5 2.5h5L16 13h4',
  clock: 'M12 7v5l3 2M12 21a9 9 0 110-18 9 9 0 010 18z',
  users: 'M9 12a4 4 0 100-8 4 4 0 000 8zM2 21a7 7 0 0114 0M17 3a4 4 0 010 8M22 21a7 7 0 00-5-6.7',
  user: 'M12 12a4 4 0 100-8 4 4 0 000 8zM4 21a8 8 0 0116 0',
  percent: 'M19 5L5 19M7.5 9.5a2 2 0 100-4 2 2 0 000 4zM16.5 18.5a2 2 0 100-4 2 2 0 000 4z',
  calendar: 'M4 7h16v13H4zM4 11h16M8 4v3M16 4v3',
  heart: 'M12 21s-7-4.5-7-10a4 4 0 017-2.6A4 4 0 0119 11c0 5.5-7 10-7 10z',
  bookmark: 'M6 4h12v17l-6-4-6 4V4z',
  info: 'M12 8h.01M11 12h1v4h1M12 21a9 9 0 110-18 9 9 0 010 18z',
  question: 'M9.2 9.3a2.9 2.9 0 115.4 1.5c-.6 1-1.6 1.4-2.1 2.2-.3.5-.4.9-.4 1.5M12 17.5h.01M12 21a9 9 0 110-18 9 9 0 010 18z',
  check: 'M5 12.5l4.5 4.5L19 7.5',
  checkCircle: 'M8 12.5l3 3 5-6M12 21a9 9 0 110-18 9 9 0 010 18z',
  alert: 'M12 9v4M12 17h.01M10.3 3.9L2.4 18a2 2 0 001.7 3h15.8a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z',
  xCircle: 'M15 9l-6 6M9 9l6 6M12 21a9 9 0 110-18 9 9 0 010 18z',
  chart: 'M4 20V10M10 20V4M16 20v-6M22 20H2',
  trend: 'M3 17l6-6 4 4 8-8M15 7h6v6',
  file: 'M7 3h7l5 5v13H7V3zM14 3v5h5M10 13h6M10 17h4',
  folder: 'M4 7a2 2 0 012-2h3l2 2h7a2 2 0 012 2v8a2 2 0 01-2 2H6a2 2 0 01-2-2V7z',
  search: 'M11 18a7 7 0 100-14 7 7 0 000 14zM20 20l-4-4',
  plus: 'M12 5v14M5 12h14',
  trash: 'M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3',
  message: 'M4 5h16v11H8l-4 4V5zM8 9h8M8 12h5',
  star: 'M12 3l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.3 6.8 19.1l1-5.8-4.3-4.1 5.9-.9z',
  shield: 'M12 3l8 3v6c0 5-3.5 8.5-8 9-4.5-.5-8-4-8-9V6l8-3zM9 12l2 2 4-4',
  flag: 'M5 21V4M5 4h11l-2 4 2 4H5',
  layers: 'M12 3l9 5-9 5-9-5 9-5zM3 13l9 5 9-5',
  target: 'M12 21a9 9 0 110-18 9 9 0 010 18zM12 16a4 4 0 110-8 4 4 0 010 8zM12 12h.01',
  rocket: 'M5 15c-1.5 1.5-2 4-2 6 2 0 4.5-.5 6-2M9 13l2 2M14.5 4.5C17 2 21 3 21 3s1 4-1.5 6.5L13 16l-5-5 6.5-6.5zM15 9h.01',
  bell: 'M6 8a6 6 0 1112 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 003.4 0',
  arrow: 'M5 12h14M13 6l6 6-6 6',
  home: 'M3 11l9-7 9 7M5 10v10h5v-6h4v6h5V10',
  logout: 'M15 4h3a2 2 0 012 2v12a2 2 0 01-2 2h-3M10 17l-5-5 5-5M5 12h11',
  settings: 'M12 15a3 3 0 100-6 3 3 0 000 6zM19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-2.9 1.2V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-2.9-1.2l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00-1.2-2.9H3a2 2 0 110-4h.1a1.7 1.7 0 001.2-2.9l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 002.9-1.2V3a2 2 0 114 0v.1a1.7 1.7 0 002.9 1.2l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 001.2 2.9H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z',
  globe: 'M12 21a9 9 0 110-18 9 9 0 010 18zM3 12h18M12 3c2.5 2.6 3.7 5.6 3.7 9s-1.2 6.4-3.7 9c-2.5-2.6-3.7-5.6-3.7-9S9.5 5.6 12 3z',
  lock: 'M6 11h12v10H6zM8 11V7a4 4 0 018 0v4',
  image: 'M4 5h16v14H4zM4 16l5-5 4 4 3-3 4 4M15 9.5a1.5 1.5 0 100-3 1.5 1.5 0 000 3z',
  'chevron-up': 'M6 15l6-6 6 6',
  'chevron-down': 'M6 9l6 6 6-6',
  eye: 'M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12zM12 15a3 3 0 100-6 3 3 0 000 6z',
  upload: 'M12 16V4M7 9l5-5 5 5M4 16v3a1 1 0 001 1h14a1 1 0 001-1v-3',
  pencil: 'M4 20h4L19 9l-4-4L4 16v4zM14 6l4 4',
  phone: 'M5 4h3.6l1.7 4.4-2.2 1.5a12 12 0 006 6l1.5-2.2L20 15.4V19a1.5 1.5 0 01-1.6 1.5A15.5 15.5 0 013.5 5.6 1.5 1.5 0 015 4z',
  copy: 'M9 9V5.5A1.5 1.5 0 0110.5 4h8A1.5 1.5 0 0120 5.5v8a1.5 1.5 0 01-1.5 1.5H15M5.5 9h8A1.5 1.5 0 0115 10.5v8a1.5 1.5 0 01-1.5 1.5h-8A1.5 1.5 0 014 18.5v-8A1.5 1.5 0 015.5 9z',
  print: 'M7 9V4h10v5M7 17H5.5A1.5 1.5 0 014 15.5v-5A1.5 1.5 0 015.5 9h13a1.5 1.5 0 011.5 1.5v5a1.5 1.5 0 01-1.5 1.5H17M7 14h10v6H7z',
  bolt: 'M13 2L4 14h7l-1 8 9-12h-7l1-8z',
  minus: 'M5 12h14',
  // a small text editor
  list: 'M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01',
  listNumbers: 'M10 6h10M10 12h10M10 18h10M4 5l1.5-1v4.5M3.8 14.3c.3-1.2 2.4-1.1 2.4.2 0 1-2.4 1.8-2.4 3h2.6',
  alignRight: 'M3 6h18M9 12h12M7 18h14',
  alignCenter: 'M3 6h18M7 12h10M5 18h14',
  alignLeft: 'M3 6h18M3 12h12M3 18h14',
  undo: 'M9 14L4 9l5-5M4 9h10.5a5.5 5.5 0 010 11H11',
  redo: 'M15 14l5-5-5-5M20 9H9.5a5.5 5.5 0 000 11H13',
  eraser: 'M4 7V4h16v3M5 20h6M13 4L8 20M15 15l5 5M20 15l-5 5',
} as const

export type UiIconKey = keyof typeof UI_ICONS

/** A key of UI_ICONS → its path; anything else is taken as a raw path. */
export const uiIconPath = (icon?: string | null): string | undefined =>
  icon ? ((UI_ICONS as Record<string, string>)[icon] ?? icon) : undefined
