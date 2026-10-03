export const THEME_KEY = "sitemirror-theme";

/** Inline script (runs before first paint) that applies a pinned theme without a flash. */
export const THEME_SCRIPT = `try{var t=localStorage.getItem("${THEME_KEY}");if(t==="light"||t==="dark"){document.documentElement.classList.add("theme-"+t);var m=document.querySelector('meta[name="color-scheme"]');if(m)m.content=t}}catch(e){}`;
