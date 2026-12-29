import { CONTENT_ICONS } from '~/utils/adminContent'
import { UI_ICONS } from '~/utils/uiIcons'

/** Icons (24×24 stroke paths) of the portal side menus, by name: drawn by layouts/portal.vue and by admin → «ترتيب القائمة». */
export const PORTAL_ICONS: Record<string, string> = {
  dashboard: 'M4 5h7v7H4zM13 5h7v4h-7zM13 11h7v8h-7zM4 14h7v5H4z',
  opportunities: 'M3 7h18M3 12h18M3 17h12',
  interests: 'M12 21s-7-4.5-7-10a4 4 0 017-2.6A4 4 0 0119 11c0 5.5-7 10-7 10z',
  nominations: 'M12 3l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.3 6.8 19.1l1-5.8-4.3-4.1 5.9-.9z',
  info: 'M12 8h.01M11 12h1v4h1M12 21a9 9 0 110-18 9 9 0 010 18z',
  meetings: 'M4 7h16v13H4zM4 11h16M8 4v3M16 4v3',
  saved: 'M6 4h12v17l-6-4-6 4V4z',
  profile: 'M12 12a4 4 0 100-8 4 4 0 000 8zM4 21a8 8 0 0116 0',
  projects: 'M4 7a2 2 0 012-2h3l2 2h7a2 2 0 012 2v8a2 2 0 01-2 2H6a2 2 0 01-2-2V7z',
  access: 'M5 11h14v10H5zM8 11V7a4 4 0 118 0v4',
  memberships: 'M16 11a4 4 0 10-8 0 4 4 0 008 0zM3 21a9 9 0 0118 0M19 8l2 2 3-3',
  users: 'M9 12a4 4 0 100-8 4 4 0 000 8zM2 21a7 7 0 0114 0M17 3a4 4 0 010 8M22 21a7 7 0 00-5-6.7',
  settings: 'M12 15a3 3 0 100-6 3 3 0 000 6zM19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z',
  criteria: 'M9 11l3 3L22 4M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11',
  reports: 'M4 20V10M10 20V4M16 20v-6M22 20H2',
  impact: 'M3 17l6-6 4 4 8-8M15 7h6v6',
  audit: 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2M9 12h6M9 16h6',
  content: 'M4 4h16v16H4zM8 8h8M8 12h8M8 16h5',
  back: 'M10 19l-7-7 7-7M3 12h18',
  agreements: 'M7 3h7l5 5v13H7V3zM14 3v5h5M10 12h6M10 16h3M15 18.5l1.5 1.5 3-3',
  messages: 'M4 5h16v11H8l-4 4V5zM8 9h8M8 12h5',
  calls: UI_ICONS.phone,
  // a screen on its stand: a project is presented to somebody
  'project-meetings': 'M4 5h16v11H4zM12 16v4M8 20h8M9 10.5l2 2 4-4',
  team: 'M8 11a3 3 0 100-6 3 3 0 000 6zM16 11a3 3 0 100-6 3 3 0 000 6zM2 20a6 6 0 0112 0M12 20a6 6 0 0110 0',
  events: 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4M9 14h2v2H9z',
  ...Object.fromEntries(Object.entries(CONTENT_ICONS).map(([k, d]) => [`content-${k}`, d])),
  // «ترتيب القائمة»
  arrange: 'M4 7h9M4 12h9M4 17h6M18 5v14M15 8l3-3 3 3M15 16l3 3 3-3',
}
