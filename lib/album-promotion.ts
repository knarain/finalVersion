export interface AlbumPromotion {enabled:boolean;message:string;phone:string}
export const defaultAlbumPromotion:AlbumPromotion={enabled:true,message:"For weddings, portraits and event photography, call Rashmi Photography.",phone:"+919705997571"}
export function albumPromotion(value:unknown):AlbumPromotion {
  if(!value||typeof value!=="object")return defaultAlbumPromotion
  const candidate=value as AlbumPromotion
  if(typeof candidate.enabled!=="boolean"||typeof candidate.message!=="string"||candidate.message.length>160||typeof candidate.phone!=="string"||!/^\+[1-9]\d{6,14}$/.test(candidate.phone))return defaultAlbumPromotion
  return {enabled:candidate.enabled,message:candidate.message,phone:candidate.phone}
}
