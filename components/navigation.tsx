"use client"

import { useState, useEffect, useRef } from "react"
import { Menu, X } from "lucide-react"
import { adminToken, clearAdminSession } from "@/lib/admin-session"
import { useRouter } from 'next/navigation'

export function Navigation() {
  const menu = useRef<HTMLDialogElement>(null)
  const [isScrolled, setIsScrolled] = useState(false)
  const [isLoggedIn, setIsLoggedIn] = useState(false)
  const router = useRouter()

  useEffect(() => {
    // Check if user is logged in
    const token = localStorage.getItem('token')
    const user = localStorage.getItem('user')
    setIsLoggedIn(!!adminToken() || (!!token && !!user))
  }, [])

  const handleLogout = () => {
    clearAdminSession()
    localStorage.removeItem('token')
    localStorage.removeItem('user')
    setIsLoggedIn(false)
    router.push('/')
  }

  const [active, setActive] = useState("home")
  const sections = ["Home","About","Gallery","Packages","Contact"]
  useEffect(() => {
    const update = () => {
      setIsScrolled(window.scrollY > 50)
      const current = Array.from(document.querySelectorAll("main section[id]"))
        .filter(section => section.getBoundingClientRect().top <= 140).pop()
      setActive(current?.id || "home")
    }
    update()
    window.addEventListener("scroll", update, {passive:true})
    return () => window.removeEventListener("scroll", update)
  }, [])

  const links = sections.map(label => <a key={label} href={"/#"+label.toLowerCase()}
    aria-current={active === label.toLowerCase() ? "location" : undefined}>{label}</a>)
  const account = isLoggedIn ? <><a href="/admin">Admin</a><button onClick={handleLogout}>Logout</button></>
    : <a className="account" href="/login">Client Login</a>
  return <header className={"mast"+(isScrolled ? " solid" : "")}>
    <nav>{links.slice(0,3)}</nav>
    <a className="brand" href="/#home">Rashmi<small>Photography</small></a>
    <nav>{links.slice(3)}{account}</nav>
    <div className="compact">{account}<button aria-label="Open menu" onClick={()=>menu.current?.showModal()}><Menu/></button></div>
    <dialog ref={menu} className="mobile-menu" aria-label="Navigation">
      <button aria-label="Close menu" onClick={()=>menu.current?.close()}><X/></button>
      <nav onClick={()=>menu.current?.close()}>{links}{account}</nav>
    </dialog>
  </header>
}
