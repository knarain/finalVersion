import AlbumClient from './album-client'
export { generateStaticParams } from './generateStaticParams'

export const metadata = { title: 'Album Gallery | Rashmi Photography', robots: { index: false, follow: false } }

export default function Page() {
  return <AlbumClient />
}
