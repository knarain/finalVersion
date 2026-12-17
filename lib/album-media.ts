import {backendBase} from "./backend-base"

/** Resolve the existing PHP album storage mount without switching environments. */
export function resolveAlbumMediaUrl(path: string, base: string | undefined, origin: string): string | undefined {
  if (typeof path !== "string" || !path.trim()) return undefined
  if (/^https?:\/\//i.test(path)) {
    if (!base) return path
    try {
      const url=new URL(path),backend=new URL(base.replace(/\/+$/, "")+"/",origin)
      // Confirmed legacy API output omits /backend for local album storage.
      // Only repair an absolute URL belonging to this same backend environment.
      if(url.origin===backend.origin && url.pathname.startsWith("/uploads/albums/")) {
        url.pathname=backend.pathname.replace(/\/$/, "")+url.pathname
        return url.href
      }
    } catch {return undefined}
    return path
  }
  if (/^[a-z][a-z0-9+.-]*:/i.test(path) || path.startsWith("//")) return undefined
  if (path.startsWith("/backend/")) return path
  if (!base) return undefined
  return base.replace(/\/+$/, "")+"/"+path.replace(/^\/+/, "").replace(/^backend\//, "")
}

export function albumMediaUrl(path: string) {
  return resolveAlbumMediaUrl(path,backendBase,typeof window === "undefined" ? "https://www.rashmiphotography.com" : window.location.origin)
}
