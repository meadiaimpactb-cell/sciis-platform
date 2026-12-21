/**
 * Page modes (tokens.css): the introduction pages, membership and sign-in use the night mode «مساء الرياض»; everything
 * where people read figures or fill in forms — directories, profiles, workspaces — stays light. The home page is light
 * under a night front (its hero and stages carry data-theme="dark" themselves).
 */
const NIGHT = /^\/(en\/)?(about|impact-investing|for-investors|for-entrepreneurs|for-startups|for-opportunity-owners|membership)\/?$|^\/(en\/)?auth(\/|$)/
export const isNightPage = (path: string) => NIGHT.test(path)
