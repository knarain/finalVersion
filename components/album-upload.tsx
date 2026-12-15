"use client"

import { useEffect, useRef, useState, type ChangeEvent } from "react"
import axios from "axios"
import { backendBase } from "@/lib/backend-base"
import { adminToken } from "@/lib/admin-session"
import "./album-upload.css"

type Status = "pending" | "reading" | "uploading" | "retrying" | "success" | "failed" | "uncertain" | "cancelled"
interface Photo {
  id: number
  file: File
  url: string
  hash: string
  status: Status
  progress: number
  note: string
}
const active = new Set<Status>(["reading", "uploading", "retrying"])
const labels: Record<Status, string> = {
  pending: "Pending", reading: "Preparing", uploading: "Uploading",
  retrying: "Waiting to retry", success: "Uploaded", failed: "Failed",
  uncertain: "Check gallery before retry", cancelled: "Cancelled"
}
function size(bytes: number) {
  return bytes < 1024 ? bytes + " B" : bytes < 1024 * 1024 ? (bytes/1024).toFixed(1) + " KB" : (bytes/1024/1024).toFixed(1) + " MB"
}
function readFile(file: File, signal: AbortSignal) {
  return new Promise<string>((resolve, reject) => {
    const reader = new FileReader()
    const abort = () => { reader.abort(); reject(new Error("Cancelled")) }
    signal.addEventListener("abort", abort, {once:true})
    reader.onloadend = () => signal.removeEventListener("abort", abort)
    reader.onload = () => resolve(String(reader.result))
    reader.onerror = () => reject(new Error("Unable to read this photograph."))
    reader.readAsDataURL(file)
  })
}
function wait(ms: number, signal: AbortSignal) {
  return new Promise<void>((resolve, reject) => {
    const abort = () => { clearTimeout(timer); reject(new Error("Cancelled")) }
    const timer = setTimeout(() => { signal.removeEventListener("abort", abort); resolve() }, ms)
    signal.addEventListener("abort", abort, {once:true})
  })
}

export default function AlbumUpload({albumId}: {albumId:string}) {
  const [photos, setPhotos] = useState<Photo[]>([])
  const [running, setRunning] = useState(false)
  const [online, setOnline] = useState(true)
  const [selecting, setSelecting] = useState(false)
  const [notice, setNotice] = useState("")
  const jobs = useRef(new Map<number,AbortController>())
  const urls = useRef(new Set<string>())
  const hashes = useRef(new Set<string>())
  const nextId = useRef(0)
  const mounted = useRef(true)
  const library = useRef<HTMLInputElement>(null)
  const camera = useRef<HTMLInputElement>(null)
  const selectionLock = useRef(false)

  function update(id: number, patch: Partial<Photo>) {
    if (mounted.current) setPhotos(previous => previous.map(photo => photo.id === id ? {...photo,...patch} : photo))
  }
  useEffect(() => {
    mounted.current = true
    const sync = () => setOnline(navigator.onLine)
    sync()
    window.addEventListener("online",sync)
    window.addEventListener("offline",sync)
    return () => {
      mounted.current = false
      window.removeEventListener("online",sync)
      window.removeEventListener("offline",sync)
      jobs.current.forEach(controller => controller.abort())
      urls.current.forEach(url => URL.revokeObjectURL(url))
    }
  }, [])
  const unfinished = photos.some(photo => photo.status !== "success" && photo.status !== "cancelled")
  useEffect(() => {
    const warn = (event: BeforeUnloadEvent) => {
      event.preventDefault()
      event.returnValue = ""
    }
    if (unfinished || selecting) window.addEventListener("beforeunload",warn)
    return () => window.removeEventListener("beforeunload",warn)
  }, [unfinished,selecting])

  async function select(event: ChangeEvent<HTMLInputElement>) {
    const files = Array.from(event.currentTarget.files || [])
    event.currentTarget.value = ""
    if (selectionLock.current) return
    selectionLock.current = true
    setSelecting(true)
    let duplicates = 0, rejected = 0
    try {
      for (const file of files) {
        // These formats are decoded by the existing PHP GD image handler.
        if (!["image/jpeg","image/png","image/webp","image/gif"].includes(file.type) || !file.size) {
          rejected++
          continue
        }
        const hash = Array.from(new Uint8Array(await crypto.subtle.digest("SHA-256", await file.arrayBuffer())))
          .map(byte => byte.toString(16).padStart(2,"0")).join("")
        if (hashes.current.has(hash)) { duplicates++; continue }
        if (!mounted.current) return
        hashes.current.add(hash)
        const url = URL.createObjectURL(file)
        urls.current.add(url)
        const photo: Photo = {id:++nextId.current,file,url,hash,status:"pending",progress:0,note:""}
        setPhotos(previous => [...previous,photo])
      }
      setNotice([duplicates ? duplicates + " duplicate selections skipped." : "",
        rejected ? rejected + " unsupported or empty files skipped. Select JPEG, PNG, WebP or GIF. For HEIC, export as JPEG." : ""].filter(Boolean).join(" "))
    } catch {
      setNotice("Some photographs could not be read. Files already selected remain in the queue. Please select the remaining files again.")
    } finally {
      selectionLock.current = false
      if (mounted.current) setSelecting(false)
    }
  }

  async function upload(photo: Photo, controller: AbortController) {
    let sent = false
    try {
      update(photo.id,{status:"reading",note:"",progress:0})
      const image = await readFile(photo.file,controller.signal)
      for (let attempt = 0; attempt < 4; attempt++) {
        if (controller.signal.aborted) throw new Error("Cancelled")
        const token = adminToken()
        if (!token) {
          setRunning(false)
          update(photo.id,{status:"failed",note:"Sign in again before retrying."})
          return
        }
        if (!navigator.onLine) {
          update(photo.id,{status:"pending",note:"Waiting for connection.",progress:0})
          return
        }
        update(photo.id,{status:"uploading",note:""})
        sent = true
        try {
          const response = await axios.post(backendBase + "/api/admin/albums/" + albumId + "/images",
            {images:[image]}, {
              signal:controller.signal, withCredentials:true, timeout:120000,
              headers:{Authorization:"Bearer " + token,"Content-Type":"application/json"},
              onUploadProgress:event => update(photo.id,{
                progress:Math.min(99, Math.round((event.progress ?? (event.total ? event.loaded/event.total : 0))*100))
              })
            })
          if (response.status === 200 && Array.isArray(response.data?.results?.uploaded) &&
              response.data.results.uploaded.length === 1) {
            update(photo.id,{status:"success",progress:100,note:"Confirmed by server."})
          } else {
            update(photo.id,{status:Array.isArray(response.data?.results?.uploaded) && response.data.results.uploaded.length === 0 ? "failed" : "uncertain",note:response.data?.message === "Images uploaded successfully" ?
              "Server did not confirm a saved image. The format may be unsupported." :
              response.data?.message || "Server did not confirm a saved image."})
          }
          return
        } catch (error) {
          const status = axios.isAxiosError(error) ? error.response?.status : undefined
          if (status === 429 && attempt < 3) {
            sent = false
            const retryAfter = Number(axios.isAxiosError(error) && error.response?.headers?.["retry-after"])
            const delay = Math.max(1000 * 2 ** attempt, Number.isFinite(retryAfter) ? retryAfter * 1000 : 0)
            update(photo.id,{status:"retrying",note:"Rate limited. Retrying in " + Math.ceil(delay/1000) + " seconds.",progress:0})
            await wait(delay,controller.signal)
            continue
          }
          if (controller.signal.aborted) throw error
          if (status === 401 || status === 403) {
            setRunning(false)
            update(photo.id,{status:"failed",note:"Session expired or permission denied. Sign in and check access before retrying."})
          } else if (!status || status >= 500) {
            update(photo.id,{status:"uncertain",note:"Response lost or server error. Check this album before retrying to avoid duplicates."})
          } else {
            update(photo.id,{status:"failed",note:axios.isAxiosError(error) ?
              error.response?.data?.message || "Upload rejected (HTTP " + status + ")." : "Upload failed."})
          }
          return
        }
      }
    } catch (error) {
      update(photo.id,{status:sent?"uncertain":controller.signal.aborted?"cancelled":"failed",
        note:sent?"Upload interrupted. Check this album before retrying.":controller.signal.aborted?"Cancelled before sending.":"Unable to read this photograph."})
    } finally {
      jobs.current.delete(photo.id)
      if (mounted.current) setPhotos(previous => [...previous])
    }
  }

  useEffect(() => {
    if (!running || !online) return
    for (const photo of photos) {
      if (jobs.current.size >= 3) break
      if (photo.status !== "pending" || jobs.current.has(photo.id)) continue
      const controller = new AbortController()
      jobs.current.set(photo.id,controller)
      void upload(photo,controller)
    }
    if (!photos.some(photo => photo.status === "pending" || active.has(photo.status)) && jobs.current.size === 0) {
      setRunning(false)
    }
  }, [photos,running,online])

  function retry() {
    setPhotos(previous => previous.map(photo => photo.status === "failed" ? {...photo,status:"pending",progress:0,note:""} : photo))
    setRunning(true)
  }
  const success = photos.filter(photo => photo.status === "success").length
  const failed = photos.filter(photo => photo.status === "failed" || photo.status === "uncertain").length
  const pending = photos.filter(photo => photo.status === "pending" || active.has(photo.status)).length
  const total = photos.reduce((sum,photo) => sum+photo.file.size,0)
  const progress = total ? Math.round(photos.reduce((sum,photo) => sum+photo.file.size*photo.progress,0)/total) : 0
  const imagePage = "/admin/albums/" + albumId + "/album-images/"
  return <div className="album-upload">
    <h1>Upload Photos</h1>
    <p>Add photographs to album {albumId}. Your original files are sent unchanged. The server processes the gallery copies.</p>
    <div className="upload-status" role="status">
      <strong>{online ? "Online" : "Offline — queued photos will wait"}</strong>
      <span>{photos.length} selected · {size(total)}</span>
      <progress aria-label="Overall transfer progress" value={progress} max="100"/>
      <span>{progress}% transferred · {success} successful · {pending} pending · {failed} failed or unconfirmed</span>
    </div>
    <div className="upload-actions">
      <input ref={library} aria-label="Photo library" type="file" multiple accept="image/jpeg,image/png,image/webp,image/gif" onChange={select} hidden/>
      <input ref={camera} aria-label="Camera" type="file" accept="image/*" capture="environment" onChange={select} hidden/>
      <button disabled={selecting} onClick={() => library.current?.click()}>Choose photos</button>
      <button disabled={selecting} onClick={() => camera.current?.click()}>Take a photo</button>
      <button disabled={running || !pending || !online || selecting} onClick={() => setRunning(true)}>Start uploads</button>
      <button disabled={!running} onClick={() => setRunning(false)}>Pause queue</button>
      <button disabled={!photos.some(photo => photo.status === "failed")} onClick={retry}>Retry failed</button>
      <button disabled={!pending} onClick={() => {
        setRunning(false)
        setPhotos(previous => previous.map(photo => photo.status === "pending" ? {...photo,status:"cancelled",note:"Cancelled before sending."} : photo))
      }}>Cancel pending</button>
    </div>
    {selecting && <p role="status">Checking selected photographs for duplicates…</p>}
    {notice && <p role="status">{notice}</p>}
    <p>Keep this page open until uploads finish. Queued files are held in this browser tab. The camera option depends on your device.
      Transfer reaching 100% does not mean the server has finished saving.</p>
    <a href={imagePage} target="_blank" rel="noopener noreferrer">Check album images in a new tab</a>
    <div className="upload-grid">
      {photos.map(photo => <article key={photo.id}>
        <img src={photo.url} alt={"Selected photo " + photo.file.name} loading="lazy"/>
        <div className="upload-card-body">
          <strong>{photo.file.name}</strong><span>{size(photo.file.size)}</span>
          <progress aria-label={"Progress for " + photo.file.name} value={photo.progress} max="100"/>
          <span>{labels[photo.status]} · {photo.progress}%</span>
          {photo.note && <p>{photo.note}</p>}
          {photo.status === "uncertain" && <button onClick={() => {
            if (confirm("Check the album in a new tab first. Retrying may create a duplicate if the first upload was saved. Retry anyway?")) {
              update(photo.id,{status:"pending",progress:0,note:""})
              setRunning(true)
            }
          }}>Review and retry</button>}
          {(photo.status === "failed" || photo.status === "cancelled") && <button onClick={() => {
            update(photo.id,{status:"pending",progress:0,note:""});setRunning(true)
          }}>Retry photo</button>}
          {active.has(photo.status) && <button onClick={() => jobs.current.get(photo.id)?.abort()}>Stop this upload</button>}
        </div>
      </article>)}
    </div>
    {photos.length > 0 && !pending && <p role="status">Upload summary · {success} saved · {failed} failed or unconfirmed · {photos.filter(photo => photo.status === "cancelled").length} cancelled.
      Refresh the guest gallery to see server-confirmed photographs.</p>}
  </div>
}
