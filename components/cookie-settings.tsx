"use client"

import {useEffect,useRef,useState} from "react"

const storageKey="rashmi-cookie-notice-v1"
const settingsEvent="rashmi-open-cookie-settings"

export function CookieSettingsLink(){
  return <button type="button" onClick={()=>window.dispatchEvent(new Event(settingsEvent))}>Cookie Settings</button>
}

export function CookieNotice(){
  const [visible,setVisible]=useState(false)
  const dialog=useRef<HTMLDialogElement>(null)
  useEffect(()=>{
    try{setVisible(localStorage.getItem(storageKey)!=="acknowledged")}catch{setVisible(true)}
    const open=()=>dialog.current?.showModal()
    window.addEventListener(settingsEvent,open)
    return()=>window.removeEventListener(settingsEvent,open)
  },[])
  function acknowledge(){
    try{localStorage.setItem(storageKey,"acknowledged")}catch{}
    setVisible(false)
    dialog.current?.close()
  }
  return <>
    {visible&&<aside className="cookie-notice" aria-label="Cookie information">
      <div><strong>Your privacy, simply explained</strong><p>We use essential cookies and local storage for sign-in, album access and website preferences. This frontend does not load analytics or advertising trackers.</p></div>
      <div className="cookie-actions"><button type="button" onClick={()=>dialog.current?.showModal()}>Cookie Settings</button><button type="button" className="cookie-primary" onClick={acknowledge}>Got it</button></div>
    </aside>}
    <dialog ref={dialog} className="cookie-dialog" aria-labelledby="cookie-title" aria-describedby="cookie-description">
      <h2 id="cookie-title">Cookie Settings</h2>
      <p id="cookie-description">Cookies and browser storage help keep sign-in and protected albums working.</p>
      <h3>Essential storage <span>Always active</span></h3>
      <p>Used for authentication, album access, security and interface preferences. Dismissing this notice does not change your login or album permissions.</p>
      <h3>Analytics and advertising</h3><p>No analytics or advertising trackers are integrated into this frontend. There are no optional tracking categories to enable.</p>
      <p><a href="/cookie-policy/">Read the Cookie Policy</a></p>
      <div className="cookie-actions"><button type="button" onClick={()=>dialog.current?.close()}>Close</button><button type="button" className="cookie-primary" onClick={acknowledge}>Got it</button></div>
    </dialog>
  </>
}
