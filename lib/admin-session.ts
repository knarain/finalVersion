export function adminToken() {
  return localStorage.getItem("adminToken") || undefined
}

export function clearAdminSession() {
  for (const key of ["adminInfo", "loginData", "adminUsername", "roleId", "menu", "adminExpiresAt", "auth_token", "adminToken"]) {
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
