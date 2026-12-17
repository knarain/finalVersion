"use client"
import {useEffect,useState} from "react"
export function AlbumPageNavigation({page,pages,onPage,top=false}:{page:number;pages:number;onPage:(page:number)=>void;top?:boolean}) {
  const [target,setTarget]=useState(String(page))
  useEffect(()=>setTarget(String(page)),[page])
  if(pages<=1)return null
  const suffix=top?" (top)":""
  return <nav aria-label={"Album pages"+suffix} className="album-page-navigation">
    <div><button disabled={page===1} aria-label={"First page"+suffix} onClick={()=>onPage(1)}>First</button>
      <button disabled={page===1} aria-label={top?"Previous page (top)":undefined} onClick={()=>onPage(page-1)}>Previous</button>
      <span aria-live="polite">{page} / {pages}</span>
      <button disabled={page>=pages} aria-label={top?"Next page (top)":undefined} onClick={()=>onPage(page+1)}>Next</button>
      <button disabled={page>=pages} aria-label={"Last page"+suffix} onClick={()=>onPage(pages)}>Last</button></div>
    <form onSubmit={event=>{event.preventDefault();const value=Number(target);if(Number.isInteger(value)&&value>=1&&value<=pages)onPage(value)}}>
      <label>Go to page<input aria-label={"Go to page"+suffix} type="number" min="1" max={pages} required step="1" value={target} onChange={event=>setTarget(event.target.value)}/></label>
      <button aria-label={"Go to selected page"+suffix}>Go</button>
    </form>
  </nav>
}
