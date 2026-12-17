"use client"

import {homepagePhotos, emptySections, type HomepagePhotos, type HomepageSection} from "@/lib/homepage-images"
import {createContext, useContext, useEffect, useRef, useState, type ReactNode} from "react"
import {ChevronDown, ChevronLeft, ChevronRight, Pause, Play} from "lucide-react"

const HomepagePhotoContext = createContext<HomepagePhotos>(emptySections<string>())

export function HomepageImages({children}: {children: ReactNode}) {
  const [images, setImages] = useState<HomepagePhotos>(emptySections<string>())
  useEffect(() => {
    let request: AbortController | undefined
    const refresh = () => {
      if (document.hidden) return
      request?.abort()
      request = new AbortController()
      homepagePhotos(request.signal).then(setImages).catch(() => {
        // Keep the last successfully loaded collection during a network failure.
      })
    }
    refresh()
    const timer = window.setInterval(refresh, 60000)
    window.addEventListener("focus", refresh)
    document.addEventListener("visibilitychange", refresh)
    window.addEventListener("homepage-images-updated", refresh)
    const storage = (event: StorageEvent) => { if (event.key === "homepage-images-updated") refresh() }
    window.addEventListener("storage", storage)
    return () => {
      request?.abort(); clearInterval(timer)
      window.removeEventListener("focus", refresh)
      document.removeEventListener("visibilitychange", refresh)
      window.removeEventListener("homepage-images-updated", refresh)
      window.removeEventListener("storage", storage)
    }
  }, [])
  return <HomepagePhotoContext.Provider value={images}>{children}</HomepagePhotoContext.Provider>
}

export function ManagedPhoto({section, index=0}: {section: HomepageSection, index?: number}) {
  const images = useContext(HomepagePhotoContext)
  const url = images[section][index]
  if (!url) return null
  return <LoadingPhoto key={url} url={url}/>
}

function LoadingPhoto({url}: {url: string}) {
  const [state, setState] = useState("loading")
  return <img src={url} className="managed-photo" data-state={state}
    onLoad={() => setState("ready")} onError={() => setState("error")}
    alt="Rashmi Photography public portfolio photograph" width="1024" height="1024" loading="lazy" />
}

export function Hero() {
  const [slide, setSlide] = useState(0)
  const [playing, setPlaying] = useState(false)
  const [visible, setVisible] = useState(true)
  const slides = useContext(HomepagePhotoContext).hero
  useEffect(() => {setSlide(current => current < slides.length ? current : 0)}, [slides.length])
  useEffect(() => {
    const motion = matchMedia("(prefers-reduced-motion: reduce)")
    const sync = () => setPlaying(!motion.matches)
    const visibility = () => setVisible(!document.hidden)
    visibility()
    document.addEventListener("visibilitychange", visibility)
    sync()
    motion.addEventListener("change",sync)
    const observer = new IntersectionObserver(entries => entries.forEach(entry => {
      if (entry.isIntersecting) {
        entry.target.classList.add("arrived")
        observer.unobserve(entry.target)
      }
    }))
    document.querySelectorAll(".spread > *, .chapter > h2, .portfolio img, .interlude img").forEach(el=>observer.observe(el))
    return () => { observer.disconnect(); motion.removeEventListener("change",sync); document.removeEventListener("visibilitychange",visibility) }
  },[])
  useEffect(()=>{
    if (!playing || !visible || slides.length < 2) return
    const timer = setTimeout(()=>setSlide((slide+1)%slides.length),8000)
    return ()=>clearTimeout(timer)
  },[slide,playing,visible,slides.length])
  function move(direction:number) {
    setPlaying(false)
    setSlide((slide+direction+slides.length)%slides.length)
  }
  return <section id="home" className={playing ? "playing" : ""} aria-label="Wedding highlights">
    {slides.map((url,i)=><div key={url+i} className={"frame frame-"+i+(i===slide?" current":"")} aria-hidden={slide!==i}>
      {[slide,(slide+1)%slides.length,(slide-1+slides.length)%slides.length].includes(i) && <img src={url} alt={"Public wedding and celebration photography by Rashmi Photography, photograph " + (i+1)} width="1920" height="1080" loading={i===slide?"eager":"lazy"} fetchPriority={i===slide?"high":"low"}/>}
    </div>)}
    <h1 className="sr-only">Wedding Photographers in Hyderabad - Rashmi Photography</h1>
    {slides.length > 1 && <div className="controls">
      <button aria-label="Previous photograph" onClick={()=>move(-1)}><ChevronLeft/></button>
      {String(slide+1).padStart(2,"0")} <span key={slide} className="progress"/> {String(slides.length).padStart(2,"0")}
      <button aria-label="Next photograph" onClick={()=>move(1)}><ChevronRight/></button>
      <button aria-label={playing?"Pause slideshow":"Play slideshow"} onClick={()=>setPlaying(!playing)}>{playing?<Pause size={16}/>:<Play size={16}/>}</button>
    </div>}
    <a className="down" href="/#services" aria-label="Explore photography services"><ChevronDown/></a>
  </section>
}

export function Statistics() {
  const stats = useRef<HTMLDivElement>(null)
  const [progress,setProgress] = useState(1)
  useEffect(()=>{
    if (matchMedia("(prefers-reduced-motion: reduce)").matches) return
    let frame:number
    const observer = new IntersectionObserver(([entry])=>{
      if (!entry.isIntersecting) return
      observer.disconnect()
      const start = performance.now()
      function tick(now:number) {
        const elapsed = Math.min(1,Math.max(0,(now-start)/1100))
        setProgress(1-(1-elapsed)**3)
        if (elapsed<1) frame=requestAnimationFrame(tick)
      }
      frame=requestAnimationFrame(tick)
    })
    observer.observe(stats.current!)
    return ()=>{observer.disconnect(); cancelAnimationFrame(frame)}
  },[])
  return <div className="stats" ref={stats}>{[500,12,1000].map((n,i)=>
    <div key={n}><strong>{Math.round(n*progress)}+</strong>{["Weddings","Years experience","Happy clients"][i]}</div>)}</div>
}
