import {seo, site, homeTitle, homeDescription} from "@/lib/seo"
import type React from "react"
import type { Metadata } from "next"
import { GeistSans } from "geist/font/sans"
import { GeistMono } from "geist/font/mono"
import "./globals.css"
import "./cookies.css"
import {CookieNotice} from "@/components/cookie-settings"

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
  ...seo("/", homeTitle, homeDescription),
  metadataBase: new URL(site),
  authors: [{ name: "Rashmi Photography", url: site }],
  creator: "Rashmi Photography",
  publisher: "Rashmi Photography",
}

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode
}>) {
  return (
    <html lang="en-IN" className="scroll-smooth">
      <head>
        <meta name="theme-color" content="#191917" />
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
      </head>
      <body className={`font-Morgan ${GeistSans.variable} ${GeistMono.variable} dark antialiased`}>{children}<CookieNotice/></body>
    </html>
  )
}
