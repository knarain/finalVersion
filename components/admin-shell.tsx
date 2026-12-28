"use client"

import { backendBase } from "@/lib/backend-base"
import {createContext, useContext, useEffect, useState} from "react"
import {usePathname} from "next/navigation"
import axios from "axios"
import AdminHeader from "./admin-header"
import AdminSidebar from "./admin-sidebar"
import {adminToken, clearAdminSession, expireSession} from "@/lib/admin-session"

export interface Profile {
  id: number
  username: string
  email: string | null
  created_at?: string
  two_factor_enabled: boolean
}

const Account = createContext<{
  profile: Profile
  update: (profile: Profile) => void
  logout: () => void
} | null>(null)

export function useAccount() {
  const account = useContext(Account)
  if (!account) throw new Error("Account unavailable")
  return account
}

export const adminApi = backendBase + "/api/admin"

export function parseProfile(body: any): Profile {
  const data = body?.results ?? body?.data
  if (!data?.id || !data.username || data.two_factor_enabled == null) {
    throw new Error("Invalid profile response")
  }
  return {...data, two_factor_enabled: Boolean(Number(data.two_factor_enabled))}
}

export default function AdminShell({children}: {children: React.ReactNode}) {
  const [profile, update] = useState<Profile | null>(null)
  const [error, setError] = useState("")
  const [attempt, retry] = useState(0)
  const [collapsed, collapse] = useState(false)
  const [mobile, open] = useState(false)
  const pathname = usePathname()
  const parts = pathname.split("/").filter(Boolean).slice(1)
  const title = /^\/admin\/albums\/\d+\/?$/.test(pathname) ? `Album ${parts[parts.length - 1]}` : (parts[parts.length - 1] || "Dashboard").replace(/-/g, " ").replace(/\b\w/g, c => c.toUpperCase())

  async function logout() {
    const token = adminToken()
    if (token) {
      try {
        await axios.post(adminApi + "/logout", {}, {headers:{Authorization:"Bearer " + token}, timeout:10000})
      } catch (error) {
        // An expired/revoked session is already unusable. A connection failure is not a successful revocation.
        if (!axios.isAxiosError(error) || ![401,403].includes(error.response?.status || 0)) {
          setError("Could not revoke your session. Check your connection and retry Sign out.")
          return
        }
      }
    }
    update(null)
    clearAdminSession()
    window.location.replace("/login/")
  }

  useEffect(() => {
    document.title = title + " | Rashmi Photography Admin"
    open(false)
    document.querySelector(".workspace main")?.scrollTo(0,0)
  }, [pathname, title, profile?.id])

  useEffect(() => {
    const token = adminToken()
    const expires = Number(localStorage.getItem("adminExpiresAt"))
    if (!token || (expires && expires <= Date.now())) {
      clearAdminSession()
      window.location.replace("/login/")
      return
    }
    let live = true
    function expired() {
      update(null)
      window.location.replace("/login/?expired=1")
    }
    function storage(event: StorageEvent) {
      if (event.key === "adminToken" || event.key === null) {
        update(null)
        window.location.reload()
      }
    }
    const timer = expires ? window.setTimeout(expireSession, expires - Date.now()) : undefined
    window.addEventListener("adminExpired", expired)
    window.addEventListener("storage", storage)
    const interceptor = axios.interceptors.response.use(undefined, error => {
      if (live && error.response?.status === 401 &&
          error.config?.headers?.Authorization === "Bearer " + token &&
          error.config?.url?.startsWith(backendBase + "/api/")) {
        expireSession()
      }
      return Promise.reject(error)
    })

    async function verify() {
      if (!live) return
      try {
        const response = await axios.get(adminApi + "/profile-settings", {
          headers: {Authorization: "Bearer " + token},
          withCredentials: true,
          timeout: 15000
        })
        if (!live || adminToken() !== token) return
        const account = parseProfile(response.data)
        localStorage.setItem("adminToken", token!)
        localStorage.removeItem("auth_token")
        localStorage.removeItem("loginData")
        localStorage.setItem("adminUsername", account.username)
        update(account)
      } catch (error) {
        if (!live) return
        const status = axios.isAxiosError(error) && error.response?.status
        if (status === 403) {
          clearAdminSession()
          window.location.replace("/login/")
        }
        else if (status !== 401) setError("Unable to verify your account. Check your connection and try again.")
      }
    }
    queueMicrotask(verify)
    return () => {
      live = false
      clearTimeout(timer)
      axios.interceptors.response.eject(interceptor)
      window.removeEventListener("adminExpired", expired)
      window.removeEventListener("storage", storage)
    }
  }, [attempt])

  if (!profile) return <div className="admin-wait" role="status">
    {error ? <div>{error}<button onClick={() => {setError(""); retry(attempt + 1)}}>Retry</button>
      <button onClick={logout}>Sign in again</button></div> : <span>Checking session…</span>}
  </div>

  return <Account.Provider value={{profile, update, logout}}>
    {error && <p role="alert">{error} <button onClick={logout}>Retry Sign out</button></p>}
    <div className={`workspace ${collapsed ? "collapsed" : ""} ${mobile ? "drawer" : ""}`}
      onKeyDown={event => {if (event.key === "Escape") open(false)}}>
      {mobile && <button className="scrim" aria-label="Close navigation" onClick={() => open(false)}/>}
      <AdminSidebar/>
      <div className="admin-body">
        <AdminHeader title={title} toggle={() => matchMedia("(max-width: 900px)").matches
          ? open(!mobile) : collapse(!collapsed)}/>
        <main>{children}</main>
      </div>
    </div>
  </Account.Provider>
}
