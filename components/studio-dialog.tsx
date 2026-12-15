"use client"

import { useEffect, useRef, type ReactNode } from "react"
import { X } from "lucide-react"

export function Details({label,close,children,full=false}:{
  label:string
  close:()=>void
  children:ReactNode
  full?:boolean
}) {
  const ref = useRef<HTMLDialogElement>(null)
  useEffect(()=>{
    const dialog = ref.current!
    dialog.showModal()
    return ()=>dialog.close()
  },[])
  return <dialog ref={ref} className={full?"viewer":"details"} aria-label={label}
    onCancel={close} onClick={event=>{if(event.target===event.currentTarget) close()}}>
    <div>
      <button type="button" aria-label="Close" className="dismiss" onClick={close}><X/></button>
      {children}
    </div>
  </dialog>
}
