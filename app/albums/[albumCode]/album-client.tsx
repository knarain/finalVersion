'use client'

import { albumUpdateEvent } from "@/lib/album-updates"
import { albumSessions } from "@/lib/album-sessions"
import { backendBase } from "@/lib/backend-base"
import {albumMediaUrl} from "@/lib/album-media"
import {AlbumPromotion} from "@/components/album-promotion"
import {AlbumPageNavigation} from "@/components/album-page-navigation"
import {albumPromotion,defaultAlbumPromotion} from "@/lib/album-promotion"
import {gallerySorts,gallerySort,comparePhotos,type GallerySort} from "@/lib/gallery-options"
import { useCallback, useEffect, useState, useRef } from 'react'
import { AlbumAuthModal } from "@/components/album-auth-modal"
import { Details } from "@/components/studio-dialog"
import { ChevronLeft, ChevronRight } from "lucide-react"
import axios from 'axios'

interface Image {
  id: number
  albumId?: number
  fileName: string
  fileUrl: string
  caption?: string
  isDownload?: boolean
}

export default function AlbumClient() {
  const [code, setCode] = useState("")
  const [page, setPage] = useState(1)
  const [pages, setPages] = useState(1)
  const [locked, setLocked] = useState(false)
  const [revision, setRevision] = useState(0)
  const [ratios,setRatios]=useState<Record<number,string>>({})
  const [view,setView]=useState<"grid"|"full">("grid")
  const [promotion,setPromotion]=useState(defaultAlbumPromotion)
  const [sort,setSort]=useState<GallerySort>("oldest")
  const [pageSize,setPageSize]=useState(12)
  const [preferencesReady,setPreferencesReady]=useState(false)
  const [supportsSorting,setSupportsSorting]=useState(false)
  const activeRef=useRef<number|null>(null)
  useEffect(()=>{
    setSort(gallerySort(new URLSearchParams(location.search).get("sort")))
    setView(new URLSearchParams(location.search).get("view")==="full"?"full":"grid")
    const controller=new AbortController()
    axios.get(backendBase+"/api/gallery-preferences",{signal:controller.signal,timeout:10000}).then(({data})=>{
      const value=Number(data?.results?.pageSize)
      if(Number.isInteger(value)&&value>=1&&value<=100)setPageSize(value)
      setPromotion(albumPromotion(data?.results?.promotion))
    }).catch(()=>{}).finally(()=>{if(!controller.signal.aborted)setPreferencesReady(true)})
    return()=>controller.abort()
  },[])
  function chooseView(value:"grid"|"full"){
    setView(value)
    const url=new URL(location.href);url.searchParams.set("view",value);history.replaceState(null,"",url)
  }
  function goPage(value:number){
    setPage(value)
    window.scrollTo({top:0,behavior:matchMedia("(prefers-reduced-motion: reduce)").matches?"auto":"smooth"})
  }
  function chooseSort(value:string){
    const next=gallerySort(value);setSort(next);setPage(1)
    const url=new URL(location.href);url.searchParams.set("sort",next);history.replaceState(null,"",url)
  }

  useEffect(() => {
    const match = location.pathname.match(/^\/albums\/([a-z0-9]+)\/?$/i)
    if (match) setCode(match[1])
    else {
      setError("Invalid album link.")
      setLoading(false)
    }
  }, [])

  const [downloadError, setDownloadError] = useState<string | null>(null)
  async function downloadPhoto(image: Image, quality: string) {
    setDownloadError(null)
    try {
      const session = albumSessions().get(code)
      const {data} = await axios.get(backendBase + "/api/images/download/" + image.id + "/" + quality, {
        responseType: "blob", headers: session ? {Authorization: "Bearer " + session.token} : {}, timeout: 60000,
      })
      const url = URL.createObjectURL(data)
      const link = document.createElement("a")
      link.href = url; link.download = (quality === "hd" ? "HD_" : "Normal_") + image.fileName
      document.body.appendChild(link); link.click(); link.remove()
      setTimeout(() => URL.revokeObjectURL(url), 30000)
    } catch {
      setDownloadError("Download unavailable. Check your album access and try again.")
    }
  }

  async function authenticate(email: string, password: string, captcha_id: string, captcha_text: string) {
    const {data} = await axios.post(backendBase + "/api/albums/code/" + code + "/authenticate",
      {email, password, captcha_id, captcha_text})
    const session = data.results
    if (!session?.token || !session.expiresAt) return false
    const sessions = albumSessions()
    sessions.set(code, {token: session.token, expiresAt: session.expiresAt})
    localStorage.setItem("authenticatedAlbums", JSON.stringify([...sessions]))
    setRevision(value => value + 1)
    return true
  }


  const [active, setActive] = useState<number | null>(null)
  const [images, setImages] = useState<Image[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [refreshWarning, setRefreshWarning] = useState(false)
  const refresh = useRef<() => void>(() => {})
  activeRef.current=active
  const activeImage = images.find(image => image.id === active)
  const activeIndex = images.findIndex(image => image.id === active)

  useEffect(() => {
    if (!code || !preferencesReady) return
    const controller = new AbortController()
    let stopped = false, inFlight = false, queued = false, initialized = false, denied = false
    let previousLastPage = 1, newestId = 0
    let baseIds = new Set<number>()
    let albumId: number | undefined
    let debounce: ReturnType<typeof setTimeout> | undefined

    setLoading(true)
    setError(null)
    setImages([])
    setActive(null)
    setRefreshWarning(false)

    async function getPage(number: number, requestedSort:GallerySort=sort) {
      const token = albumSessions().get(code)?.token
      const {data} = await axios.get(backendBase + "/api/albums/code/" + code + "/images", {
        signal: controller.signal, timeout: 15000,
        headers: token ? {Authorization: "Bearer " + token} : {},
        // Only this live list bypasses caches. Image URLs remain unchanged.
        params: {page:number, page_size:pageSize, sort:requestedSort, _refresh:Date.now()}
      })
      const result = data?.results
      const rows: Image[] = Array.isArray(result) ? result : result?.images
      if (!Array.isArray(rows) || rows.some(image => !Number.isSafeInteger(Number(image.id)) || Number(image.id)<=0 || !image.fileUrl)) throw new Error("Invalid album response")
      const lastPage = Math.max(1, Number(result.pagination?.total_pages ?? result.pagination?.totalPages) || 1)
      if (!Number.isFinite(lastPage)) throw new Error("Invalid album pagination")
      return {rows, lastPage,sorting:result.galleryOptions?.supportsSorting===true}
    }
    function schedule() {
      if (stopped || denied || document.visibilityState !== "visible") return
      clearTimeout(debounce)
      debounce = setTimeout(() => { void load() }, 100)
    }
    async function load() {
      if (stopped || denied) return
      if (inFlight) { queued = true; return }
      inFlight = true
      try {
        if (!initialized) setLoading(true)
        const current = await getPage(page)
        const refreshed = [...current.rows]
        if(current.sorting){
          // Discover only the newest upload delta, independently of the displayed sort/page.
          let newestPage=1,more=true
          while(more){
            const latest=newestPage===1&&page===1&&sort==="newest"?current:await getPage(newestPage,"newest")
            refreshed.push(...latest.rows)
            more=initialized && latest.rows.length>0 && latest.rows.every(image=>Number(image.id)>newestId) && newestPage<latest.lastPage
            newestPage++
          }
        }else{
          // Compatibility while the optional sorting update has not reached the server.
          const firstTail=initialized?Math.min(previousLastPage,current.lastPage):current.lastPage
          for(let tail=firstTail;tail<=current.lastPage;tail++)if(tail!==page)refreshed.push(...(await getPage(tail)).rows)
        }
        if (stopped) return
        const unique = new Map<number,Image>()
        for (const image of refreshed) unique.set(Number(image.id), {...image,id:Number(image.id)})
        const freshBase = current.rows.map(image => ({...image,id:Number(image.id)}))
        const currentIds = new Set(freshBase.map(image => image.id))
        const oldBase = baseIds
        const priorNewest = newestId
        const additions=initialized&&refreshed.some(image=>Number(image.id)>priorNewest)
        albumId = refreshed.find(image => image.albumId != null)?.albumId ?? albumId

        if (!initialized) {
          setImages([...new Map(freshBase.map(image => [image.id,image])).values()])
        } else {
          setImages(previous => {
            const visible = previous
              .filter(image => !oldBase.has(image.id) || currentIds.has(image.id) || (additions&&image.id===activeRef.current))
              .map(image => unique.get(image.id) || image)
            const known = new Set(visible.map(image => image.id))
            for (const image of [...freshBase,...unique.values()].filter(image => currentIds.has(image.id) || image.id > priorNewest)) {
              if (!known.has(image.id)) { visible.push(image); known.add(image.id) }
            }
            if(current.sorting)visible.sort(comparePhotos(sort))
            // The backend repeats the album-wide download flag on every image.
            const flag = refreshed[0]?.isDownload
            if (typeof flag === "boolean" && refreshed.every(image => image.isDownload === flag)) {
              return visible.map(image => ({...image,isDownload:flag}))
            }
            return visible
          })
        }
        baseIds = currentIds
        newestId = [...unique.keys()].reduce((latest,id) => Math.max(latest,id),newestId)
        previousLastPage = current.lastPage
        initialized = true
        setSupportsSorting(current.sorting)
        setPages(current.lastPage)
        setLocked(false)
        setError(null)
        setRefreshWarning(false)
      } catch (err: any) {
        if (stopped || controller.signal.aborted) return
        const status = err.response?.status
        if (status === 401 || status === 403 || status === 404) {
          denied = true
          setImages([])
          setActive(null)
          setLocked(status === 401)
          setError(status === 401 ? "Sign in to access this album." :
            status === 403 ? "You no longer have access to this album." : "Album not found.")
        } else if (initialized) {
          setRefreshWarning(true)
        } else {
          setError("Unable to load photographs. Check your connection and retry.")
        }
      } finally {
        inFlight = false
        if (!stopped) setLoading(false)
        if (queued) { queued = false; schedule() }
      }
    }
    function onNotification(event: Event) {
      const id = (event as CustomEvent<{albumId?: string}>).detail?.albumId
      if (albumId == null || !id || String(albumId) === String(id)) schedule()
    }
    function onStorage(event: StorageEvent) {
      if (event.key !== albumUpdateEvent || !event.newValue) return
      try {
        const update = JSON.parse(event.newValue)
        if (albumId == null || String(albumId) === String(update.albumId)) schedule()
      } catch {}
    }
    refresh.current = schedule
    void load()
    const interval = setInterval(schedule, 15000)
    window.addEventListener("focus", schedule)
    window.addEventListener("online", schedule)
    window.addEventListener(albumUpdateEvent, onNotification)
    window.addEventListener("storage", onStorage)
    document.addEventListener("visibilitychange", schedule)
    return () => {
      stopped = true
      controller.abort()
      clearInterval(interval)
      clearTimeout(debounce)
      window.removeEventListener("focus", schedule)
      window.removeEventListener("online", schedule)
      window.removeEventListener(albumUpdateEvent, onNotification)
      window.removeEventListener("storage", onStorage)
      document.removeEventListener("visibilitychange", schedule)
    }
  }, [code, page, revision, sort, pageSize, preferencesReady])

  useEffect(() => {
    if (active !== null && !images.some(image => image.id === active)) setActive(null)
  }, [images, active])

  const touch = useRef(0)
  const step = useCallback((delta:number) => {
    setActive(id => {
      if (id === null || !images.length) return null
      const index = images.findIndex(image => image.id === id)
      return images[(index + delta + images.length) % images.length].id
    })
  }, [images])

  useEffect(() => {
    if (active === null) return
    const navigate = (event: KeyboardEvent) => {
      if (event.key === "ArrowLeft") step(-1)
      if (event.key === "ArrowRight") step(1)
    }
    window.addEventListener("keydown", navigate)
    return () => window.removeEventListener("keydown", navigate)
  }, [active, step])

  if (loading) {
    return (
      <div className="client-album min-h-screen bg-black flex items-center justify-center text-white">
        <div className="text-center">
          <div className="w-12 h-12 border-4 border-amber-400 border-t-transparent rounded-full animate-spin mx-auto mb-4"></div>
          <p className="text-gray-400">Loading album images...</p>
        </div>
      </div>
    )
  }

  if (error) {
    return (
      <div className="client-album min-h-screen bg-black flex items-center justify-center text-white p-4">
        <div className="text-center max-w-md">
          <div className="text-5xl mb-4">⚠️</div>
          <h1 className="text-2xl font-bold mb-2">Album access</h1>
          <AlbumAuthModal isOpen={locked} onClose={() => setLocked(false)}
            albumName="Private album" albumCode={code} onAuthenticate={authenticate} />
          {error === "Sign in to access this album." &&
            <button onClick={() => setLocked(true)}>Sign in</button>}
          <p className="text-gray-400 mb-6">{error}</p>
          <AlbumPromotion promotion={promotion}/>
          {!locked && error.startsWith("Unable to load photographs.") && <button className="mr-5" onClick={() => refresh.current()}>Retry</button>}
          <a
            href="/#gallery"
            className="inline-block bg-amber-400 text-black px-6 py-2 rounded-lg font-semibold hover:bg-amber-500 transition-colors"
          >
            Back to Gallery
          </a>
        </div>
      </div>
    )
  }

  return (
    <div className="client-album min-h-screen bg-black text-white">
      <div className="bg-gray-900 border-b border-gray-800 py-6 px-4 sticky top-0 z-40">
        <div className="max-w-7xl mx-auto flex justify-between items-center">
          <h1 className="text-2xl font-light tracking-wide text-amber-400">Album Gallery</h1>
          <a
            href="/#gallery"
            className="text-gray-400 hover:text-white transition-colors text-sm"
          >
            ← Back to Gallery
          </a>
        </div>
      </div>
      <div className="max-w-7xl mx-auto px-4 py-8">
        <AlbumPromotion promotion={promotion}/>
        <div className="album-view-options">
          <label>Sort photographs<select value={supportsSorting?sort:"oldest"} disabled={!supportsSorting} onChange={event=>chooseSort(event.target.value)}>
            {(Object.keys(gallerySorts) as GallerySort[]).map(key=><option key={key} value={key}>{gallerySorts[key]}</option>)}
          </select></label>
          <div role="group" aria-label="Photo layout" className="album-view-switch">
            <button aria-pressed={view==="grid"} onClick={()=>chooseView("grid")}>Grid view</button>
            <button aria-pressed={view==="full"} onClick={()=>chooseView("full")}>Full photos</button>
          </div>
          <span>{pageSize} photos per page</span>
          {!supportsSorting&&<span className="album-options-note">Sorting requires the album API update.</span>}
        </div>
        <AlbumPageNavigation page={page} pages={pages} onPage={goPage} top/>
        <div className={"grid album-photo-grid "+(view==="full"?"full-view":"compact-view")}>
          {images.map((image, index) => (
            <button onClick={()=>setActive(image.id)}
              key={image.id}
              style={{aspectRatio:ratios[image.id]||"2 / 3"}}
              className="album-photo bg-gray-800 rounded-lg overflow-hidden cursor-pointer group relative"
            >
              <img loading="lazy"
                onLoad={event=>{const photo=event.currentTarget;if(photo.naturalWidth&&photo.naturalHeight){const ratio=photo.naturalWidth+" / "+photo.naturalHeight;setRatios(current=>current[image.id]===ratio?current:{...current,[image.id]:ratio})}}}
                src={albumMediaUrl(image.fileUrl)}
                alt={image.caption || `Image ${index + 1}`}
                className="album-photo-image"
              />
            </button>
          ))}
        </div>
        {activeImage && <Details full label="Album viewer" close={()=>setActive(null)}>
          <div className="lightbox"
            onTouchStart={event=>{touch.current=event.touches[0].clientX}}
            onTouchEnd={event=>{
              const delta=event.changedTouches[0].clientX-touch.current
              if(Math.abs(delta)>60) step(delta<0?1:-1)
            }}>
            <img key={active} src={albumMediaUrl(activeImage.fileUrl)}
              alt={activeImage.caption || `Image ${activeIndex+1}`}/>
            <button aria-label="Previous image" onClick={()=>step(-1)}><ChevronLeft/></button>
            <span aria-live="polite">{activeIndex+1} / {images.length}</span>
            <button aria-label="Next image" onClick={()=>step(1)}><ChevronRight/></button>
            {activeImage.isDownload === true && ["normal", "hd"].map(quality =>
              <a key={quality} download href={backendBase + "/api/images/download/" + activeImage.id + "/" + quality}
                onClick={event => {event.preventDefault(); void downloadPhoto(activeImage, quality)}}>
                Download {quality.toUpperCase()}
              </a>)}
          </div>
        </Details>}
        {downloadError && <p role="alert" className="text-center mt-4">{downloadError}</p>}
        {refreshWarning && <p role="status" className="text-center text-gray-400 text-sm mt-5">
          Refresh delayed. Your displayed photographs have been kept. <button onClick={() => refresh.current()}>Retry refresh</button>
        </p>}
        <div className="text-center mt-8 text-gray-400 text-sm">
          {pages>1 ? <AlbumPageNavigation page={page} pages={pages} onPage={goPage}/> : <>Total images: {images.length}</>}
        </div>
      </div>
    </div>
  )
}