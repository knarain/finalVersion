import { backendBase } from "./backend-base"

export interface HeroImage {
  id: number
  imageUrl: string
  displayOrder: number
  isActive: boolean
}

export function heroUrl(path: string) {
  if (/^https?:\/\//i.test(path) || path.startsWith("/backend/")) return path
  return backendBase + "/" + path.replace(/^\/+/, "")
}

export async function publicSlides(signal: AbortSignal): Promise<string[]> {
  const options = {signal, cache: "no-store" as const}
  const response = await fetch(backendBase + "/api/hero-images", options)
  if (response.status === 404) {
    // Older installations publish a curated list rather than the PHP endpoint.
    const legacy = await fetch("/hero-images.json", options)
    if (!legacy.ok) throw new Error("Hero feed unavailable")
    return (await legacy.json()).heroImages.filter((url: string) => url.startsWith("/images/"))
  }
  if (!response.ok) throw new Error("Hero feed unavailable")
  const images: HeroImage[] = (await response.json()).results
  return images.filter(image => image.isActive === true && image.imageUrl)
    .sort((a,b) => a.displayOrder - b.displayOrder || a.id - b.id)
    .map(image => heroUrl(image.imageUrl))
}
