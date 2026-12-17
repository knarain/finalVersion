import {backendBase} from "./backend-base"
import {heroUrl, publicSlides} from "./hero-images"

export const sections = {
  hero: {label:"Hero slideshow",max:20}, portfolio: {label:"Stories We Captured",max:12},
  weddings: {label:"Weddings",max:1}, portraits: {label:"Portraits",max:1}, corporate: {label:"Corporate",max:1},
  intro: {label:"Introduction",max:2}, about: {label:"About",max:1}, quote: {label:"Quotation",max:1},
  packages: {label:"Package cards",max:30}, login: {label:"Login page",max:1}
} as const
export type HomepageSection = keyof typeof sections
export type HomepagePhotos = Record<HomepageSection,string[]>
export type Assignments = Record<HomepageSection,number[]>
export function emptySections<T>(): Record<HomepageSection,T[]> {
  return {hero:[],portfolio:[],weddings:[],portraits:[],corporate:[],intro:[],about:[],quote:[],packages:[],login:[]}
}
export function legacySections(images: string[]): HomepagePhotos {
  return {hero:images.slice(0,2),portfolio:images.slice(2,6),weddings:images.slice(6,7),portraits:images.slice(7,8),corporate:images.slice(8,9),intro:images.slice(9,11),about:images.slice(11,12),quote:images.slice(12,13),packages:images.slice(13),login:images.slice(0,1)}
}
export async function homepagePhotos(signal: AbortSignal): Promise<HomepagePhotos> {
  const response = await fetch(backendBase + "/api/homepage-images",{signal,cache:"no-store"})
  // Older backends keep the current layout until the optional module is installed.
  if (response.status === 404) return legacySections(await publicSlides(signal))
  if (!response.ok) throw new Error("Homepage photographs unavailable")
  const body = (await response.json()).results
  if (!body?.sections || typeof body.sections !== "object") throw new Error("Invalid homepage photographs")
  const result = emptySections<string>()
  for (const key of Object.keys(sections) as HomepageSection[]) {
    if (!Array.isArray(body.sections[key]) || body.sections[key].some((url: unknown)=>typeof url !== "string")) throw new Error("Invalid section photographs")
    result[key] = body.sections[key].map(heroUrl)
  }
  return result
}
