export const albumUpdateEvent = "rashmi-album-updated"

export function notifyAlbumUpdated(albumId: string) {
  const detail = {albumId, at: Date.now(), nonce: Math.random()}
  window.dispatchEvent(new CustomEvent(albumUpdateEvent, {detail}))
  try {
    // Only an identifier and timestamp are shared, never tokens or photo data.
    localStorage.setItem(albumUpdateEvent, JSON.stringify(detail))
  } catch {
    // Focus and periodic refresh still work when storage is blocked.
  }
}
