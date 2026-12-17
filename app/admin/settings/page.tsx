"use client"

import {useRef, useState, type FormEvent} from "react"
import axios from "axios"
import {GallerySettings} from "@/components/gallery-settings"
import {UserRound, ShieldCheck, KeyRound, Mail, Check, AlertCircle} from "lucide-react"
import {adminApi, parseProfile, useAccount} from "@/components/admin-shell"
import {adminToken} from "@/lib/admin-session"

const sections = [
  {label:"Profile Details", icon:UserRound},
  {label:"Security", icon:ShieldCheck},
  {label:"Two-Factor Authentication", icon:KeyRound},
  {label:"Gallery", icon:UserRound},
]

export default function SettingsPage() {
  const {profile, update, logout} = useAccount()
  const [section, select] = useState(0)
  const [email, setEmail] = useState(profile.email ?? "")
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState("")
  const [notice, notify] = useState("")
  const confirm = useRef<HTMLDialogElement>(null)
  const enabled = profile.two_factor_enabled
  const action = enabled ? "Disable" : "Enable"

  function changeSection(index: number) {
    select(index)
    setError("")
    notify("")
  }

  async function save(event: FormEvent) {
    event.preventDefault()
    if (busy) return
    const token = adminToken()
    if (!token) return logout()
    const config = {headers: {Authorization: "Bearer " + token}, withCredentials:true}
    setBusy(true)
    setError("")
    notify("")
    try {
      if (section === 0) {
        const {data} = await axios.put(adminApi + "/profile-update", {email:email.trim()}, config)
        const result = parseProfile(data)
        update(result)
        setEmail(result.email ?? "")
        notify(data.message || "Changes saved")
      } else {
        const {data} = await axios.post(adminApi + "/2fa/" + (enabled ? "disable" : "enable"), {}, config)
        const status = data.results?.two_factor_enabled
        if (typeof status !== "boolean" || status === enabled) throw new Error()
        update({...profile, two_factor_enabled:status})
        notify(data.message || "Security settings updated")
      }
    } catch (err) {
      const message = axios.isAxiosError(err) && err.response?.data?.message
      setError(typeof message === "string" ? message : "Could not save changes. Please try again.")
    } finally {
      setBusy(false)
      confirm.current?.close()
    }
  }

  return <div className="settings-view">
    <h1>Settings</h1>
    <p>Manage your studio profile and sign-in security.</p>
    <div className="settings-layout">
      <nav aria-label="Settings">
        {sections.map(({label,icon:Icon}, index) =>
          <button key={label} disabled={busy} aria-current={index===section ? "page" : undefined}
            onClick={()=>changeSection(index)}><Icon size={18}/>{label}</button>)}
      </nav>
      <section className="account-panel">
        <h2>{sections[section].label}</h2>
        {error && <p role="alert"><AlertCircle size={18}/>{error}</p>}
        {notice && <button className="account-toast" role="status" onClick={()=>notify("")}><Check size={18}/>{notice}</button>}
        {section===3 && <GallerySettings/>}
        {section===0 && <form onSubmit={save}>
          <div className="identity">
            <strong>{profile.username.slice(0,1).toUpperCase()}</strong>
            <div><h3>{profile.username}</h3><p>Studio administrator</p></div>
          </div>
          <label>Username<input readOnly value={profile.username}/></label>
          <label>Email address
            <span className="mail-field"><Mail size={17}/>
              <input type="email" required autoComplete="email" value={email}
                disabled={busy} onChange={event=>{setEmail(event.target.value); notify(""); setError("")}}/>
            </span>
          </label>
          {profile.created_at && <p>Member since {profile.created_at.split(" ")[0]}</p>}
          <div className="account-actions">
            <button type="button" disabled={busy} onClick={()=>{setEmail(profile.email ?? ""); changeSection(0)}}>Cancel</button>
            <button className="primary" disabled={busy || email.trim()===(profile.email ?? "")}>{busy?"Saving…":"Save Changes"}</button>
          </div>
        </form>}
        {section===1 && <>
          <h3>Current session</h3>
          <p>Signed in as {profile.username} on this browser.</p>
          <button onClick={logout}>Sign out</button>
          <h3>Email verification</h3>
          <p>Two-factor authentication is {enabled?"enabled":"disabled"}.</p>
          <button onClick={()=>changeSection(2)}>Manage two-factor authentication</button>
        </>}
        {section===2 && <>
          <h3>{enabled?"Enabled":"Disabled"}</h3>
          <p>When enabled, sign-in requires a verification code sent to {profile.email || "your account email"}.</p>
          {!profile.email && !enabled && <p>Add an email address in Profile Details first.</p>}
          <button className="primary" disabled={busy || (!profile.email && !enabled)}
            onClick={()=>confirm.current?.showModal()}>{action} 2FA</button>
          <dialog ref={confirm} aria-label="Confirm security change" onCancel={e=>{if(busy)e.preventDefault()}}>
            <form onSubmit={save}>
              <h2>{action} two-factor authentication?</h2>
              <p>{enabled?"Sign-in will no longer require an email code.":"Make sure you can receive codes at your account email."}</p>
              <div className="account-actions">
                <button type="button" disabled={busy} onClick={()=>confirm.current?.close()}>Cancel</button>
                <button disabled={busy} className="primary">{busy?"Saving…":"Confirm"}</button>
              </div>
            </form>
          </dialog>
        </>}
      </section>
    </div>
  </div>
}
