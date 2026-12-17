import type {AlbumPromotion as Promotion} from "@/lib/album-promotion"
export function AlbumPromotion({promotion}:{promotion:Promotion}) {
  if(!promotion.enabled)return null
  const display=promotion.phone.startsWith("+91")&&promotion.phone.length===13?promotion.phone.slice(3):promotion.phone
  return <aside className="album-promotion" aria-label="Photography enquiries">
    <div><strong>Rashmi Photography</strong><p>{promotion.message}</p></div>
    <a href={"tel:"+promotion.phone} aria-label={"Call Rashmi Photography on "+display}>Call {display}</a>
  </aside>
}
