'use client'

import { albumSessions } from "@/lib/album-sessions"
import { backendBase } from "@/lib/backend-base"
import { useCallback, useEffect, useState, useRef } from 'react'
import { AlbumAuthModal } from "@/components/album-auth-modal"
import { Details } from "@/components/studio-dialog"
import { ChevronLeft, ChevronRight } from "lucide-react"
import axios from 'axios'

interface Image {
  id: number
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

  useEffect(() => {
    const match = location.pathname.match(/^\/albums\/([a-z0-9]+)\/?$/i)
    if (match) setCode(match[1])
    else {
      setError("Invalid album link.")
      setLoading(false)
    }
  }, [])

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

  function mediaUrl(path: string) {
    if (/^https?:\/\//i.test(path) || path.startsWith("/backend/")) return path
    return backendBase + "/" + path.replace(/^\/+/, "")
  }

  const [active, setActive] = useState<number | null>(null)
  const [images, setImages] = useState<Image[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    if (!code) return
    const controller = new AbortController()
    
    const loadImages = async () => {
      try {
        setLoading(true)
        setActive(null)
        setImages([])
        setError(null)

        const token = albumSessions().get(code)?.token
        const headers: any = {
          'Content-Type': 'application/json',
        }

        if (token) {
          headers['Authorization'] = `Bearer ${token}`
        }

        const res = await axios.get(
          `${backendBase}/api/albums/code/${code}/images`,
          { headers, signal: controller.signal, params: { page, page_size: 12 } }
        )

        const result = res.data.results
        const rows = Array.isArray(result) ? result : result?.images
        if (!Array.isArray(rows)) throw new Error("Invalid album response")
        setImages(rows)
        setPages(Number(result.pagination?.total_pages ?? result.pagination?.totalPages) || 1)
      } catch (err: any) {
        if (controller.signal.aborted) return
        const needsLogin = err.response?.status === 401
        setLocked(needsLogin)
        setError(needsLogin ? "Sign in to access this album." :
          err.response?.data?.message || "Failed to load album images.")
      } finally {
        if (!controller.signal.aborted) setLoading(false)
      }
    }

    loadImages()
    return () => controller.abort()
  }, [code, page, revision])

  const touch = useRef(0)
  const step = useCallback((delta:number) => {
    setActive(i => i === null ? null : (i + delta + images.length) % images.length)
  }, [images.length])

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
          <a
            href="/"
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
            href="/"
            className="text-gray-400 hover:text-white transition-colors text-sm"
          >
            ← Back to Gallery
          </a>
        </div>
      </div>
      <div className="max-w-7xl mx-auto px-4 py-8">
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
          {images.map((image, index) => (
            <button onClick={()=>setActive(index)}
              key={image.id}
              className="aspect-square bg-gray-800 rounded-lg overflow-hidden cursor-pointer group hover:shadow-lg hover:shadow-amber-400/20 transition-all duration-300 relative"
            >
              <img loading="lazy"
                src={mediaUrl(image.fileUrl)}
                alt={image.caption || `Image ${index + 1}`}
                className="w-full h-full object-cover group-hover:scale-110 transition-transform duration-300"
              />
            </button>
          ))}
        </div>
        {active!==null && images[active] && <Details full label="Album viewer" close={()=>setActive(null)}>
          <div className="lightbox"
            onTouchStart={event=>{touch.current=event.touches[0].clientX}}
            onTouchEnd={event=>{
              const delta=event.changedTouches[0].clientX-touch.current
              if(Math.abs(delta)>60) step(delta<0?1:-1)
            }}>
            <img key={active} src={mediaUrl(images[active].fileUrl)}
              alt={images[active].caption || `Image ${active+1}`}/>
            <button aria-label="Previous image" onClick={()=>step(-1)}><ChevronLeft/></button>
            <span aria-live="polite">{active+1} / {images.length}</span>
            <button aria-label="Next image" onClick={()=>step(1)}><ChevronRight/></button>
            {images[active].isDownload === true && ["normal", "hd"].map(quality =>
              <a key={quality} download href={backendBase + "/api/images/download/" + images[active].id + "/" + quality}>
                Download {quality.toUpperCase()}
              </a>)}
          </div>
        </Details>}
        <div className="text-center mt-8 text-gray-400 text-sm">
          {pages > 1 ? <nav aria-label="Album pages" className="flex justify-center gap-6">
            <button disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</button>
            <span>{page} / {pages}</span>
            <button disabled={page >= pages} onClick={() => setPage(page + 1)}>Next</button>
          </nav> : <>Total images: {images.length}</>}
        </div>
      </div>
    </div>
  )
}