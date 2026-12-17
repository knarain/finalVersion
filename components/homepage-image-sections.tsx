"use client"

import {useCallback,useEffect,useRef,useState} from "react"
import axios from "axios"
import {adminApi} from "./admin-shell"
import {adminToken} from "@/lib/admin-session"
import {heroUrl,type HeroImage} from "@/lib/hero-images"
import {sections,emptySections,type Assignments,type HomepageSection} from "@/lib/homepage-images"

function config() {
  const token=adminToken()
  if (!token) throw new Error("Please sign in again.")
  return {headers:{Authorization:"Bearer "+token},withCredentials:true}
}
function failure(error:unknown, source: "sections" | "library" = "sections") {
  if (axios.isAxiosError(error)) {
    if (error.response?.status === 404) return source === "library"
      ? "The public image library API is unavailable. Restore the existing Hero Images routes and service on this server."
      : "The section image API is unavailable. Install the homepage image backend module."
    if (error.response?.status === 503) return "The image service is unavailable. Check the server dependencies and diagnostics."
    return error.response?.data?.message || "Unable to reach the section image service."
  }
  return error instanceof Error?error.message:"Unable to load photographs."
}
async function fetchLibrary(): Promise<HeroImage[]> {
  const photos:HeroImage[]=[]
  let totalPages=1
  for(let page=1;page<=totalPages;page++) {
    const response=await axios.get(adminApi+"/hero-images",{...config(),params:{page,page_size:50}})
    if(!Array.isArray(response.data.results?.heroImages))throw new Error("Invalid image library response.")
    photos.push(...response.data.results.heroImages)
    totalPages=Number(response.data.results.pagination?.total_pages)||1
    if(!Number.isSafeInteger(totalPages)||totalPages<page)throw new Error("Image library pagination is invalid.")
  }
  return photos
}
export function HomepageImageSections() {
  const [section,select]=useState<HomepageSection>("hero")
  const sectionRef=useRef<HomepageSection>("hero")
  const uploadTarget=useRef<HomepageSection>("hero")
  const [library,setLibrary]=useState<HeroImage[]>([])
  const [assigned,setAssigned]=useState<Assignments>(emptySections<number>())
  const [revision,setRevision]=useState(0)
  const [loaded,setLoaded]=useState(false)
  const [busy,setBusy]=useState(false)
  const [dirty,setDirty]=useState(false)
  const [error,setError]=useState("")
  const [notice,setNotice]=useState("")
  const load=useCallback(async()=>{
    setBusy(true);setError("")
    let source: "sections" | "library" = "sections"
    try {
      const settings=await axios.get(adminApi+"/homepage-images",config())
      if (!settings.data.results?.sections || !Number.isInteger(settings.data.results.revision)) throw new Error("Invalid section response.")
      for (const key of Object.keys(sections)) if (!Array.isArray(settings.data.results.sections[key])) throw new Error("Invalid section response.")
      source = "library"
      const photos=await fetchLibrary()
      setLibrary(photos);setAssigned(settings.data.results.sections);setRevision(settings.data.results.revision)
      setLoaded(true);setDirty(false)
    } catch(err){setLoaded(false);setError(failure(err,source))} finally{setBusy(false)}
  },[])
  useEffect(()=>{load()},[load])
  // Refresh the library after uploads/visibility changes, preserving pending placement edits.
  useEffect(()=>{
    const changed=async(event: Event)=>{
      if (event instanceof CustomEvent && event.detail?.source === "placements") return
      if (event instanceof CustomEvent && event.detail?.source === "upload") {
        if(!loaded){await load();return}
        const id=event.detail.id,target=uploadTarget.current,max=sections[target].max
        if(!Number.isSafeInteger(id)||id<1){setError("Photograph uploaded, but its ID was not returned. Reload the library.");return}
        setBusy(true)
        try {
          setLibrary(await fetchLibrary())
          if(max!==null&&assigned[target].length>=max){setNotice("Photograph uploaded. "+sections[target].label+" is full; remove its current photograph to choose a replacement.");return}
          setAssigned(current=>({...current,[target]:current[target].includes(id)?current[target]:[...current[target],id]}))
          setDirty(true);setNotice("Photograph added to "+sections[target].label+" draft. Save section choices to publish it.")
        }catch(error){setError(failure(error,"library"))}finally{setBusy(false)}
        return
      }
      if (dirty) {setNotice("The image library changed. Save or discard your placement edits, then reload the library.");return}
      await load()
    }
    const started=()=>{uploadTarget.current=sectionRef.current}
    window.addEventListener("homepage-image-upload-start",started)
    window.addEventListener("homepage-images-updated",changed)
    return()=>{window.removeEventListener("homepage-images-updated",changed);window.removeEventListener("homepage-image-upload-start",started)}
  },[dirty,load,loaded,assigned])
  function update(ids:number[]){setAssigned(current=>({...current,[section]:ids}));setDirty(true);setNotice("")}
  function toggle(id:number){
    const ids=assigned[section]
    if(ids.includes(id)){update(ids.filter(value=>value!==id));return}
    const max=sections[section].max
    if(max!==null&&ids.length>=max)return
    const used=usedElsewhere(id)
    if(used&&!confirm("Move this photograph from "+sections[used].label+" to "+sections[section].label+"?"))return
    setAssigned(current=>{
      const next={...current}
      if(section!=="login")for(const key of Object.keys(sections) as HomepageSection[])if(key!=="login")next[key]=current[key].filter(value=>value!==id)
      next[section]=[...next[section],id]
      return next
    })
    setDirty(true);setNotice("")
  }
  function move(index:number,direction:number){const ids=[...assigned[section]];[ids[index],ids[index+direction]]=[ids[index+direction],ids[index]];update(ids)}
  async function save(){
    setBusy(true);setError("");setNotice("")
    try {
      const response=await axios.put(adminApi+"/homepage-images",{revision,sections:assigned},config())
      setRevision(response.data.results.revision);setAssigned(response.data.results.sections);setDirty(false)
      setNotice("Section photographs saved.")
      window.dispatchEvent(new CustomEvent("homepage-images-updated",{detail:{source:"placements"}}))
      try{localStorage.setItem("homepage-images-updated",String(Date.now()))}catch{}
    }catch(err){setError(failure(err))}finally{setBusy(false)}
  }
  const usedElsewhere=(id:number)=>section!=="login"&&(Object.keys(sections) as HomepageSection[]).find(key=>key!=="login"&&key!==section&&assigned[key].includes(id))
  return <section className="homepage-section-manager bg-gray-800 rounded-lg p-5 space-y-4" aria-labelledby="section-images-heading">
    <h2 id="section-images-heading">Photographs by section</h2>
    <p>Choose a section, select photographs, then save. New uploads are added to the selected section draft. Each photograph can appear once on the homepage; the separate login page can share one.</p>
    {error&&<p role="alert">{error}</p>}
    {notice&&<p role="status">{notice}</p>}
    <div className="flex flex-wrap items-end gap-4">
      <label className="grid gap-2">Section<select aria-label="Image section" value={section} onChange={event=>{const key=event.target.value as HomepageSection;sectionRef.current=key;select(key)}}>
        {(Object.keys(sections) as HomepageSection[]).map(key=><option key={key} value={key}>{sections[key].label}</option>)}
      </select></label>
      <button disabled={busy||!loaded||!dirty} className="bg-yellow-500 px-4 py-2 rounded" onClick={save}>{busy?"Working...":"Save section choices"}</button>
      <button disabled={busy} onClick={()=>{if(!dirty||confirm("Discard unsaved section choices?"))load()}}>Reload library</button>
    </div>
    {loaded&&<>
      <p>{assigned[section].length} selected{sections[section].max===null ? " - no fixed photo limit." : " / "+sections[section].max+" maximum."} Hidden photographs stay assigned but are not shown publicly.</p>
      <ol className="section-selected">
        {assigned[section].map((id,index)=>{const photo=library.find(row=>row.id===id);return photo&&<li key={id}>
          <img src={heroUrl(photo.imageUrl)} alt={"Selected photograph "+(index+1)} width="100" height="72"/>
          <span>{index+1}{photo.isActive?"":" - Hidden"}</span>
          <button disabled={busy||index===0} onClick={()=>move(index,-1)} aria-label={"Move photograph "+(index+1)+" earlier"}>Up</button>
          <button disabled={busy||index===assigned[section].length-1} onClick={()=>move(index,1)} aria-label={"Move photograph "+(index+1)+" later"}>Down</button>
          <button disabled={busy} onClick={()=>toggle(id)} aria-label={"Remove photograph "+(index+1)}>Remove</button>
        </li>})}
      </ol>
      {!assigned[section].length&&<p>No photographs selected for this section.</p>}
      <div className="section-image-library">
        {library.map(photo=>{const used=usedElsewhere(photo.id),selected=assigned[section].includes(photo.id);return <button type="button" key={photo.id} aria-pressed={selected}
          disabled={busy||(!selected&&sections[section].max!==null&&assigned[section].length>=Number(sections[section].max))} onClick={()=>toggle(photo.id)}>
          <img src={heroUrl(photo.imageUrl)} alt={"Library photograph "+photo.id} loading="lazy" width="240" height="160"/>
          <span>{selected?"Selected":used?"Move from "+sections[used].label:"Select photograph"}{photo.isActive?"":" - Hidden"}</span>
        </button>})}
      </div>
    </>}
  </section>
}
