export function adminToken() {
  const cookie = document.cookie.split("; ").find(value => value.startsWith("adminToken="))
  return localStorage.getItem("adminToken") || cookie?.slice("adminToken=".length)
}

export function clearAdminSession() {
  for (const key of ["adminUsername", "roleId", "menu", "adminExpiresAt", "adminToken"]) {
    localStorage.removeItem(key)
  }
  for (const key of ["adminToken", "roleId"]) {
    document.cookie = key + "=; Max-Age=0; Path=/"
  }
}

export function expireSession() {
  clearAdminSession()
  window.dispatchEvent(new Event("adminExpired"))
}
