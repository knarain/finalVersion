import type { Metadata } from "next"

export const site = "https://www.rashmiphotography.com"
export const staging = process.env.NEXT_PUBLIC_API_BASE_URL?.includes("stg.rashmiphotography.com") === true
export const homeTitle = "Wedding Photographers in Hyderabad | Rashmi Photography"
export const homeDescription = "Rashmi Photography offers wedding, candid, pre-wedding and event photography in Hyderabad and Secunderabad. Explore our portfolio and photography packages."
export const publicImage = "/wedding-couple-romantic-portrait-1024.webp"

export function seo(path: string, title: string, description: string): Metadata {
  return {
    title, description,
    alternates: { canonical: site + path },
    robots: { index: !staging, follow: !staging, googleBot: { index: !staging, follow: !staging } },
    openGraph: {
      title, description, url: site + path, siteName: "Rashmi Photography", locale: "en_IN", type: "website",
      images: [{ url: site + publicImage, width: 1024, height: 1024, alt: "Wedding portrait by Rashmi Photography" }]
    },
    twitter: { card: "summary_large_image", title, description, images: [site + publicImage] }
  }
}

export const business = {
  "@type": ["ProfessionalService", "Organization"],
  "@id": site + "/#business",
  name: "Rashmi Photography", url: site + "/",
  telephone: "+919705997571", email: "contactus@rashmiphotography.com",
  logo: site + "/android-chrome-512x512-rashmi-v2.png",
  image: site + publicImage,
  areaServed: ["Hyderabad", "Secunderabad", "Bengaluru"].map(name => ({ "@type": "City", name })),
  sameAs: [
    "https://youtube.com/@rashmiphotography",
    "https://www.facebook.com/share/19j5FHKjvb/",
    "https://www.instagram.com/rashmiphotographyofficial/",
    "https://whatsapp.com/channel/0029Vb47gNW0gcfI1DfXZl09"
  ]
}

export function serialize(value: unknown) {
  return JSON.stringify(value).replace(/</g, "\\u003c")
}
