import type React from "react"
import type { Metadata } from "next"
import { GeistSans } from "geist/font/sans"
import { GeistMono } from "geist/font/mono"
import "./globals.css"

export const metadata: Metadata = {
  manifest: "/manifest-rashmi-v2.json",
  icons: {
    icon: [
      { url: "/favicon-rashmi-v2.ico", sizes: "16x16 32x32 48x48 64x64", type: "image/x-icon" },
      { url: "/favicon-16x16-rashmi-v2.png", sizes: "16x16", type: "image/png" },
      { url: "/favicon-32x32-rashmi-v2.png", sizes: "32x32", type: "image/png" },
      { url: "/icon-rashmi-v2.svg", type: "image/svg+xml" }
    ],
    apple: [{ url: "/apple-touch-icon-rashmi-v2.png", sizes: "180x180", type: "image/png" }]
  },
  metadataBase: new URL(
    process.env.NODE_ENV === "production"
      ? "https://rashmiphotography.com"
      : "http://localhost:3000"
  ),
  title: "Rashmi Photography - Capturing Happiness | Professional Wedding & Portrait Photographer",
  description:
    "Professional photography services in Hyderbad & Bengaluru, India. Specializing in weddings, portraits, and landscape photography. Capturing your most precious memories with artistic vision and technical excellence.",
  keywords:
    "photography, wedding photographer, portrait photographer, Hyderbad & Bengaluru photographer, professional photography, wedding photography, engagement photography",
  authors: [{ name: "Rashmi", url: "https://rashmiphotography.com" }],
  creator: "Rashmi Photography",
  publisher: "Rashmi Photography",
  openGraph: {
    title: "Rashmi Photography - Capturing Happiness",
    description:
      "Professional photography services specializing in weddings, portraits, and landscapes in Hyderbad & Bengaluru, India.",
    url: "https://rashmiphotography.com",
    siteName: "Rashmi Photography",
    images: [
      {
        url: "/aerial-view-of-couple-walking-on-beach-with-golden.png",
        width: 1200,
        height: 630,
        alt: "Rashmi Photography - Professional Wedding Photography",
      },
    ],
    locale: "en_US",
    type: "website",
  },
  twitter: {
    card: "summary_large_image",
    title: "Rashmi Photography - Capturing Happiness",
    description: "Professional photography services specializing in weddings, portraits, and landscapes.",
    images: ["/aerial-view-of-couple-walking-on-beach-with-golden.png"],
  },
  robots: {
    index: true,
    follow: true,
    googleBot: {
      index: true,
      follow: true,
      "max-video-preview": -1,
      "max-image-preview": "large",
      "max-snippet": -1,
    },
  },
  verification: {
    google: "your-google-verification-code",
  },
    generator: 'v0.app'
}

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode
}>) {
  return (
    <html lang="en" className="scroll-smooth">
      <head>
        <meta name="theme-color" content="#191917" />
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
      </head>
      <body className={`font-Morgan ${GeistSans.variable} ${GeistMono.variable} dark antialiased`}>{children}</body>
    </html>
  )
}
