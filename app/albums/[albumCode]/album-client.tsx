'use client'

import { useCallback, useEffect, useState, useRef } from 'react'
import { useParams } from 'next/navigation'
import { Details } from "@/components/studio-dialog"
import { ChevronLeft, ChevronRight } from "lucide-react"
import axios from 'axios'

interface Image {
  id: number
  fileName: string
  fileUrl: string
  caption?: string
}

export default function AlbumClient() {
  const params = useParams()
  const code = params.albumCode as string
  
  const [active, setActive] = useState<number | null>(null)
  const [images, setImages] = useState<Image[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    if (typeof window === 'undefined') return
    
    const loadImages = async () => {
      try {
        setLoading(true)
        setError(null)

        const stored = localStorage.getItem('authenticatedAlbums')
        let token = null

        if (stored) {
          try {
            const parsed = JSON.parse(stored)
            if (Array.isArray(parsed)) {
              const albumData = parsed.find(([albumCode]: [string, any]) => albumCode === code)
              if (albumData && new Date(albumData[1].expiresAt).getTime() > Date.now()) {
                token = albumData[1].token
              }
            } else if (parsed[code]) {
              if (new Date(parsed[code].expiresAt).getTime() > Date.now()) {
                token = parsed[code].token
              }
            }
          } catch (err) {
            console.error('Failed to parse stored tokens:', err)
          }
        }

        const headers: any = {
          'Content-Type': 'application/json',
        }

        if (token) {
          headers['Authorization'] = `Bearer ${token}`
        }

        const res = await axios.get(
          `${process.env.NEXT_PUBLIC_API_BASE_URL}/api/albums/code/${code}/images`,
          { headers }
        )

        if (res.data.results) {
          const mappedImages = (res.data.results as any[]).map((img: any) => ({
            id: img.id,
            fileName: img.fileName,
            fileUrl: img.fileUrl,
            caption: img.caption,
          }))
          setImages(mappedImages)
        } else {
          setError('Failed to load images')
        }
      } catch (err: any) {
        console.error('Error loading images:', err)
        setError(
          err.response?.data?.message || 
          'Failed to load album images. Please check your access.'
        )
      } finally {
        setLoading(false)
      }
    }

    loadImages()
  }, [code])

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
          <h1 className="text-2xl font-bold mb-2">Unable to Load Album</h1>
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
                src={`${process.env.NEXT_PUBLIC_API_BASE_URL}/${image.fileUrl}`}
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
            <img key={active} src={`${process.env.NEXT_PUBLIC_API_BASE_URL}/${images[active].fileUrl}`}
              alt={images[active].caption || `Image ${active+1}`}/>
            <button aria-label="Previous image" onClick={()=>step(-1)}><ChevronLeft/></button>
            <span aria-live="polite">{active+1} / {images.length}</span>
            <button aria-label="Next image" onClick={()=>step(1)}><ChevronRight/></button>
          </div>
        </Details>}
        <div className="text-center mt-8 text-gray-400 text-sm">
          Total images: {images.length}
        </div>
      </div>
    </div>
  )
}