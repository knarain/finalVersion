"use client"

import {publicSlides} from "@/lib/hero-images"
import {useEffect, useRef, useState} from "react"
import {ChevronDown, ChevronLeft, ChevronRight, Pause, Play} from "lucide-react"

const photos = [
  ["aerial-view-of-couple-walking-on-beach-with-golden","Newlyweds walking along the shoreline"],
  ["wedding-couple-romantic-portrait","Bride and groom in a sunlit courtyard"],
  ["bride-portrait-natural-light","Bridal portrait in window light"],
  ["wedding-reception-dance-floor","First dance beneath the lights"],
  ["family-portrait-outdoor-session","Family portrait in the garden"],
]

export function Photo({index, priority=false, wide=false}:{index:number, priority?:boolean, wide?:boolean}) {
  const [file, alt] = photos[index]
  return <img src={`/${file}-1024.webp`} alt={alt} width="1024" height="1024"
    srcSet={`/${file}-640.webp 640w, /${file}-1024.webp 1024w`}
    sizes={wide ? "100vmax" : "(max-width: 760px) 100vw, 48vw"}
    loading={priority ? "eager" : "lazy"} fetchPriority={priority ? "high" : "auto"}/>
}

export function Hero() {
  const [slide, setSlide] = useState(0)
  const [playing, setPlaying] = useState(false)
  const [slides, setSlides] = useState<string[]>([])
  useEffect(() => {
    let request: AbortController | undefined
    function refresh() {
      request?.abort()
      request = new AbortController()
      publicSlides(request.signal).then(images => {
        setSlides(images)
        setSlide(current => current < images.length ? current : 0)
      }).catch(error => {
        if (error.name !== "AbortError") setSlides([])
      })
    }
    refresh()
    window.addEventListener("focus", refresh)
    return () => { request?.abort(); window.removeEventListener("focus", refresh) }
  }, [])
  useEffect(() => {
    const motion = matchMedia("(prefers-reduced-motion: reduce)")
    const sync = () => setPlaying(!motion.matches)
    sync()
    motion.addEventListener("change",sync)
    const observer = new IntersectionObserver(entries => entries.forEach(entry => {
      if (entry.isIntersecting) {
        entry.target.classList.add("arrived")
        observer.unobserve(entry.target)
      }
    }))
    document.querySelectorAll(".spread > *, .chapter > h2, .portfolio img, .interlude img").forEach(el=>observer.observe(el))
    return () => { observer.disconnect(); motion.removeEventListener("change",sync) }
  },[])
  useEffect(()=>{
    if (!playing || slides.length < 2) return
    const timer = setTimeout(()=>setSlide((slide+1)%slides.length),8000)
    return ()=>clearTimeout(timer)
  },[slide,playing,slides.length])
  function move(direction:number) {
    setPlaying(false)
    setSlide((slide+direction+slides.length)%slides.length)
  }
  return <section id="home" className={playing ? "playing" : ""} aria-label="Wedding highlights">
    {slides.map((url,i)=><div key={url+i} className={"frame frame-"+i+(i===slide?" current":"")} aria-hidden={slide!==i}>
      <img src={url} alt={"Public wedding and celebration photography by Rashmi Photography, photograph " + (i+1)} width="1920" height="1080" loading={i===0?"eager":"lazy"} fetchPriority={i===0?"high":"auto"}/>
    </div>)}
    <div className="hero-copy">
      <h1 className="eyebrow" style={{font:"inherit", letterSpacing:".12em"}}>Wedding Photographers in Hyderabad</h1>
      <p className="creative-headline">Capturing Moments,<br/>Creating <em>Forever.</em></p>
      <p>Honest emotions. Beautiful celebrations.<br/>Stories that deserve to be remembered.</p>
      <div className="actions"><a className="paper" href="/#gallery">Explore Our Work</a><a className="ink" href="/#contact">Get In Touch</a></div>
    </div>
    {slides.length > 1 && <div className="controls">
      <button aria-label="Previous photograph" onClick={()=>move(-1)}><ChevronLeft/></button>
      {String(slide+1).padStart(2,"0")} <span key={slide} className="progress"/> {String(slides.length).padStart(2,"0")}
      <button aria-label="Next photograph" onClick={()=>move(1)}><ChevronRight/></button>
      <button aria-label={playing?"Pause slideshow":"Play slideshow"} onClick={()=>setPlaying(!playing)}>{playing?<Pause size={16}/>:<Play size={16}/>}</button>
    </div>}
    <a className="down" href="/#about" aria-label="About Rohan"><ChevronDown/></a>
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
