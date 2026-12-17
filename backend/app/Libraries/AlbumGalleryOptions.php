<?php
namespace App\Libraries;

class AlbumGalleryOptions
{
    public const SORTS = [
        'oldest'=>['id'=>'ASC'], 'newest'=>['id'=>'DESC'],
        'name_asc'=>['filename'=>'ASC','id'=>'ASC'],
        'name_desc'=>['filename'=>'DESC','id'=>'DESC'],
    ];
    public static function size($value): int
    {
        if (filter_var($value,FILTER_VALIDATE_INT) === false || (int)$value<1 || (int)$value>100) throw new \InvalidArgumentException('Photos per page must be a whole number from 1 to 100.');
        return (int)$value;
    }
    public static function defaultSize(): int
    {
        try {
            $row=\Config\Database::connect()->table('album_gallery_settings')->where('id',1)->get()->getRowArray();
            return self::size($row['page_size'] ?? 12);
        } catch (\Throwable $error) { return 12; }
    }
    public const DEFAULT_PROMOTION = ['enabled'=>true,'message'=>'For weddings, portraits and event photography, call Rashmi Photography.','phone'=>'+919705997571'];
    public static function promotion($value): array
    {
        if(!is_array($value)||!isset($value['enabled'],$value['message'],$value['phone'])||!is_bool($value['enabled'])||!is_string($value['message'])||!is_string($value['phone']))throw new \InvalidArgumentException('Provide banner visibility, message and phone number.');
        $message=trim($value['message']);$length=function_exists('mb_strlen')?mb_strlen($message):strlen($message);
        if($message===''||$length>160)throw new \InvalidArgumentException('Banner message must contain 1 to 160 characters.');
        $phone=preg_replace('/[\s()\-]/','',$value['phone']);
        if(preg_match('/^[1-9][0-9]{9}$/',$phone))$phone='+91'.$phone;
        elseif($phone!==''&&$phone[0]!=='+')$phone='+'.$phone;
        if(!preg_match('/^\+[1-9][0-9]{6,14}$/',$phone))throw new \InvalidArgumentException('Enter a valid international phone number, or a 10-digit Indian number.');
        return ['enabled'=>$value['enabled'],'message'=>$message,'phone'=>$phone];
    }
    public static function publicPreferences(): array
    {
        $promotion=self::DEFAULT_PROMOTION;
        try {
            $row=\Config\Database::connect()->table('album_gallery_settings')->where('id',1)->get()->getRowArray();
            if(!empty($row['promotion_json']))$promotion=self::promotion(json_decode($row['promotion_json'],true,512,JSON_THROW_ON_ERROR));
        }catch(\Throwable $error){}
        return ['pageSize'=>self::defaultSize(),'promotion'=>$promotion];
    }
    public static function request($request): array
    {
        $sort=$request->getGet('sort') ?? 'oldest';
        if (!is_string($sort) || !isset(self::SORTS[$sort])) $sort='oldest';
        $raw=$request->getGet('page_size');
        try {$size=$raw===null ? self::defaultSize() : self::size($raw);} catch (\InvalidArgumentException $error) {$size=self::defaultSize();}
        return ['sort'=>$sort,'pageSize'=>$size,'orderBy'=>self::SORTS[$sort],'supportsSorting'=>true];
    }
}
