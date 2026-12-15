interface AlbumSession {
  token: string
  expiresAt: string
}

// The original viewer accepted both keyed objects and serialized Map entries.
export function albumSessions() {
  const valid = new Map<string, AlbumSession>()
  try {
    const raw = JSON.parse(localStorage.getItem("authenticatedAlbums") || "[]")
    const entries = Array.isArray(raw) ? raw : Object.entries(raw)
    for (const [code, session] of entries) {
      if (typeof session?.token === "string" && Date.parse(session.expiresAt) > Date.now()) {
        valid.set(code, session)
      }
    }
  } catch {
    // Corrupt browser storage cannot grant access. The server checks each token.
  }
  return valid
}
