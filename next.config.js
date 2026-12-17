// next.config.js
/** @type {import('next').NextConfig} */
const nextConfig = {
  // Dev serves arbitrary album codes; production remains a static export.
  ...(process.env.NODE_ENV === 'production' ? { output: 'export' } : {}),
  trailingSlash: true,
  images: {
    unoptimized: true, // 👈 disables Next image optimizer (works for static hosting)
  },
}

export default nextConfig
