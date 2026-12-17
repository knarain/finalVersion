export const gallerySorts = {oldest:"Oldest uploads",newest:"Newest uploads",name_asc:"Filename A-Z",name_desc:"Filename Z-A"} as const
export type GallerySort = keyof typeof gallerySorts
export function gallerySort(value: string | null): GallerySort {
  return value && Object.hasOwn(gallerySorts,value) ? value as GallerySort : "oldest"
}
export function comparePhotos(sort:GallerySort) {
  return (a:{id:number,fileName:string},b:{id:number,fileName:string})=>{
    if(sort==="oldest")return a.id-b.id
    if(sort==="newest")return b.id-a.id
    // DB filename collation handles global order. This is only for newly merged live rows.
    const names=a.fileName.localeCompare(b.fileName,"en",{sensitivity:"base"})
    return (sort==="name_desc"?-names:names)||(sort==="name_desc"?b.id-a.id:a.id-b.id)
  }
}
