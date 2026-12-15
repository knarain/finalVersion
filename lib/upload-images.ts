import {notifyAlbumUpdated} from "./album-updates"
import axios from "axios"
import { backendBase } from "./backend-base"

export const acceptedPhotos = ".jpg,.jpeg,.png,.webp,.heic,.heif,.gif,image/jpeg,image/png,image/webp,image/heic,image/heif,image/gif"

function jpegOrientation(bytes: Uint8Array) {
  const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength)
  for (let offset=2;offset+4<bytes.length;) {
    if(bytes[offset]!==255)break
    const marker=bytes[offset+1],length=view.getUint16(offset+2)
    if(length<2||offset+2+length>bytes.length)break
    if(marker===225 && String.fromCharCode(...bytes.slice(offset+4,offset+10))==="Exif\0\0") {
      const t=offset+10
      if(t+8>bytes.length)return 1
      const little=view.getUint16(t)===0x4949
      const ifd=t+view.getUint32(t+4,little)
      if(ifd+2>bytes.length)return 1
      const count=view.getUint16(ifd,little)
      for(let i=0;i<count;i++){
        const entry=ifd+2+i*12
        if(entry+12>bytes.length)break
        if(view.getUint16(entry,little)===274)return view.getUint16(entry+8,little)
      }
    }
    offset+=2+length
  }
  return 1
}

export async function preparePhoto(file: File, progress: (value:number,note:string)=>void) {
  progress(5,"Validating file signature")
  const bytes = new Uint8Array(await file.slice(0,1024*1024).arrayBuffer())
  const ascii=(start:number,end:number)=>String.fromCharCode(...bytes.slice(start,end))
  let format=""
  if(bytes[0]===255&&bytes[1]===216&&bytes[2]===255)format="jpeg"
  else if(bytes.slice(0,8).every((v,i)=>v===[137,80,78,71,13,10,26,10][i])&&bytes.length>=8)format="png"
  else if(ascii(0,4)==="RIFF"&&ascii(8,12)==="WEBP")format="webp"
  else if(ascii(0,6)==="GIF87a"||ascii(0,6)==="GIF89a")format="gif"
  else if(ascii(4,8)==="ftyp") {
    const brands=ascii(8,Math.min(bytes.length,96))
    if(!brands.includes("avif")&&!brands.includes("avis")&&/heic|heix|hevc|hevx|mif1|msf1/.test(brands))format="heif"
  }
  const extension=file.name.split(".").pop()?.toLowerCase()
  const allowed:Record<string,string[]>={jpeg:["jpg","jpeg"],png:["png"],webp:["webp"],gif:["gif"],heif:["heic","heif"]}
  if(!format||!allowed[format].includes(extension||""))throw new Error("The filename extension does not match a supported image signature.")
  const mime:Record<string,string>={jpeg:"image/jpeg",png:"image/png",webp:"image/webp",gif:"image/gif",heif:"image/heic"}
  const source=new File([file],file.name,{type:mime[format],lastModified:file.lastModified})
  let bitmap:ImageBitmap|undefined
  let output:Blob=source
  const convert=format==="heif"||(format==="jpeg"&&jpegOrientation(bytes)!==1)
  try {
    progress(20,format==="heif"?"Decoding HEIC/HEIF primary image":"Checking image decode")
    try {bitmap=await createImageBitmap(source,{imageOrientation:"from-image",colorSpaceConversion:"default"})}
    catch(error){
      if(format!=="heif")throw new Error("Image content is corrupt or this browser cannot decode it.")
    }
    if(format==="heif"&&!bitmap){
      progress(35,"Decoding HEIC/HEIF locally")
      const {heicTo}=await import("heic-to/csp")
      try {output=await heicTo({blob:source,type:"image/jpeg",quality:0.95})}
      catch {throw new Error("HEIC/HEIF decoding failed. The image may be damaged or use an unsupported camera feature. Original preserved.")}
      bitmap=await createImageBitmap(output)
    } else if(convert&&bitmap){
      progress(70,"Encoding oriented JPEG")
      const canvas=document.createElement("canvas")
      canvas.width=bitmap.width;canvas.height=bitmap.height
      const context=canvas.getContext("2d",{colorSpace:"srgb"})
      if(!context)throw new Error("Image conversion is unavailable in this browser.")
      context.fillStyle="white";context.fillRect(0,0,canvas.width,canvas.height)
      context.drawImage(bitmap,0,0)
      output=await new Promise<Blob>((resolve,reject)=>canvas.toBlob(blob=>blob?resolve(blob):reject(new Error("JPEG encoding failed.")),"image/jpeg",0.95))
      canvas.width=canvas.height=1
    }
    if(!bitmap?.width||!bitmap?.height)throw new Error("No decodable primary image.")
    progress(100,convert?"JPEG conversion complete":"Image validated")
    return new File([output],convert?file.name.replace(/\.[^.]+$/,"")+".jpg":file.name,{type:convert?"image/jpeg":mime[format]})
  } finally {bitmap?.close()}
}

export async function albumHasUpload(albumId:string,uploaded:string,token:string,signal?:AbortSignal) {
  const filename=(url:string)=>new URL(url,location.origin).pathname.split("/").pop()
  const expected=filename(uploaded)
  if(!expected)throw new Error("The server did not return an uploaded filename.")
  for(let attempt=0;attempt<3;attempt++){
    let pages=1
    for(let page=1;page<=pages;page++){
      const {data}=await axios.get(backendBase+"/api/admin/albums/"+albumId+"/images",{
        signal,withCredentials:true,headers:{Authorization:"Bearer "+token},params:{page,page_size:50}
      })
      if(!Array.isArray(data?.results?.data))throw new Error("Unexpected album verification response.")
      if(data.results.data.some((image:{fileUrl?:string,fileName?:string,albumId?:number})=>
        (image.albumId==null||String(image.albumId)===albumId)&&
        (filename(image.fileUrl||image.fileName||"")===expected))){
        const media=await axios.get(backendBase+"/uploads/albums/"+encodeURIComponent(albumId)+"/"+encodeURIComponent(expected),{
          signal,withCredentials:true,headers:{Authorization:"Bearer "+token},responseType:"blob"
        })
        if(!String(media.headers["content-type"]||"").startsWith("image/"))throw new Error("The gallery URL did not return an image.")
        const image=await createImageBitmap(media.data)
        const valid=image.width>0&&image.height>0
        image.close()
        if(valid)notifyAlbumUpdated(albumId)
        return valid
      }
      pages=Number(data.results.pagination?.total_pages)||1
      if(!Number.isFinite(pages)||pages>10000)throw new Error("Album pagination is invalid.")
    }
    if(attempt<2)await new Promise<void>((resolve,reject)=>{
      if(signal?.aborted){reject(new Error("Verification cancelled."));return}
      const timer=setTimeout(()=>{signal?.removeEventListener("abort",abort);resolve()},1000*(attempt+1))
      const abort=()=>{clearTimeout(timer);reject(new Error("Verification cancelled."))}
      signal?.addEventListener("abort",abort,{once:true})
    })
  }
  return false
}
