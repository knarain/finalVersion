"use client"

import {useEffect, useId, useRef, useState} from "react"
import {ChevronDown} from "lucide-react"

const serviceOptions = [
  "Traditional Photography",
  "Traditional Videography",
  "Candid Photography",
  "Cinematic Videography",
  "Drone Videography",
  "LED Screen 8x12",
  "LED Screen 6x8",
  "Live Streaming",
  "QR Photoshare",
] as const

/** Uses the existing newline form value; the API still receives an unpriced string list. */
export function IncludedServicesPicker({value, onChange, disabled=false}: {
  value:string
  onChange:(value:string)=>void
  disabled?:boolean
}) {
  const id=useId()
  const menu=useRef<HTMLDetailsElement>(null)
  const trigger=useRef<HTMLElement>(null)
  const [open,setOpen]=useState(false)
  const [editorOpen,setEditorOpen]=useState(false)
  const selected=value.split(/\r?\n/).map(item=>item.trim()).filter(Boolean)
  const matches=(a:string,b:string)=>a.toLowerCase()===b.toLowerCase()

  useEffect(()=>{
    function outside(event:PointerEvent) {
      if(menu.current?.open&&!menu.current.contains(event.target as Node))menu.current.open=false
    }
    function escape(event:KeyboardEvent) {
      if(event.key==="Escape"&&menu.current?.open){
        event.preventDefault();menu.current.open=false;trigger.current?.focus()
      }
    }
    document.addEventListener("pointerdown",outside)
    document.addEventListener("keydown",escape)
    return()=>{document.removeEventListener("pointerdown",outside);document.removeEventListener("keydown",escape)}
  },[])
  useEffect(()=>{if(disabled&&menu.current)menu.current.open=false},[disabled])

  function toggle(service:string) {
    const exists=selected.some(item=>matches(item,service))
    onChange((exists?selected.filter(item=>!matches(item,service)):[...selected,service]).join("\n"))
  }

  return <div className="business-field business-services">
    <span id={id+"-label"} className="business-services-label">Included services</span>
    <details ref={menu} className="business-service-dropdown" onToggle={event=>setOpen(event.currentTarget.open)}>
      <summary ref={trigger} role="button" aria-expanded={open} aria-controls={id+"-options"} aria-label="Choose included services" aria-describedby={id+"-help"}
        aria-disabled={disabled} tabIndex={disabled?-1:0} onClick={event=>{if(disabled)event.preventDefault()}}>
        <span>{selected.length?`${selected.length} service${selected.length===1?"":"s"} selected`:"Choose services"}</span>
        <ChevronDown size={18} aria-hidden="true"/>
      </summary>
      <div id={id+"-options"} className="business-service-options" role="group" aria-labelledby={id+"-label"}>
        {serviceOptions.map(service=><label className="business-service-option" key={service}>
          <input type="checkbox" value={service} disabled={disabled}
            checked={selected.some(item=>matches(item,service))} onChange={()=>toggle(service)}/>
          <span>{service}</span>
        </label>)}
      </div>
    </details>
    <p id={id+"-help"} className="business-service-help">Choose all that apply. Services are shown without individual prices.</p>
    {selected.length>0&&<ul className="business-selected-services" aria-label="Selected included services">
      {selected.map((service,index)=><li key={index}><span>{service}</span><button type="button" disabled={disabled}
        aria-label={`Remove ${service}`} onClick={()=>onChange(selected.filter((_,position)=>position!==index).join("\n"))}>Remove</button></li>)}
    </ul>}
    <details className="business-service-editor" onToggle={event=>setEditorOpen(event.currentTarget.open)}>
      <summary role="button" aria-expanded={editorOpen} aria-controls={id+"-custom"} aria-disabled={disabled}
        tabIndex={disabled?-1:0} onClick={event=>{if(disabled)event.preventDefault()}}>Edit services or add a custom service</summary>
      <label htmlFor={id+"-custom"}>Services, one per line, without prices</label>
      <textarea id={id+"-custom"} value={value} disabled={disabled} onChange={event=>onChange(event.target.value)}/>
    </details>
  </div>
}
