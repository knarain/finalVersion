<?php
namespace App\Libraries;

/** Separate placement policy; existing hero upload contracts remain unchanged. */
class HomepageImageAssignments
{
    public const LIMITS = ['hero'=>20,'portfolio'=>12,'weddings'=>1,'portraits'=>1,'corporate'=>1,'intro'=>2,'about'=>1,'quote'=>1,'packages'=>30,'login'=>1];

    public static function defaults(array $images): array
    {
        $unique = []; $seen = [];
        foreach ($images as $image) {
            if (!(bool)$image['is_active']) continue;
            $key = self::fileKey($image['image_url']);
            if (isset($seen[$key])) continue;
            $seen[$key] = true; $unique[] = (int)$image['id'];
        }
        $result = []; $cursor = 0;
        foreach (['hero'=>2,'portfolio'=>4,'weddings'=>1,'portraits'=>1,'corporate'=>1,'intro'=>2,'about'=>1,'quote'=>1,'packages'=>30] as $key=>$size) {
            $result[$key] = array_slice($unique,$cursor,$size); $cursor += $size;
        }
        $result['login'] = array_slice($unique,0,1);
        return $result;
    }

    private static function fileKey(string $url): string
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? 'www.rashmiphotography.com');
        if ($host === 'rashmiphotography.com') $host = 'www.rashmiphotography.com';
        return $host . '/' . ltrim($parts['path'] ?? '', '/');
    }

    public static function validate($sections, array $images): array
    {
        if (!is_array($sections) || count($sections) !== count(self::LIMITS) || array_diff(array_keys($sections),array_keys(self::LIMITS))) {
            throw new \InvalidArgumentException('Provide every supported image section.');
        }
        $byId = []; foreach ($images as $image) $byId[(int)$image['id']] = $image;
        $seen = []; $clean = [];
        foreach (self::LIMITS as $key=>$max) {
            $ids = $sections[$key] ?? null;
            if (!is_array($ids) || array_values($ids) !== $ids || count($ids)>$max) throw new \InvalidArgumentException('Invalid photograph list for '.$key.'.');
            $clean[$key] = [];
            foreach ($ids as $id) {
                if (!is_int($id) || $id<1 || !isset($byId[$id])) throw new \InvalidArgumentException('Choose photographs from the existing public image library.');
                $file = self::fileKey($byId[$id]['image_url']);
                // Login is a separate page and can intentionally share a homepage photograph.
                if ($key !== 'login' && isset($seen[$file])) throw new \InvalidArgumentException('A photograph can be assigned to only one homepage position.');
                if ($key !== 'login') $seen[$file] = true;
                $clean[$key][] = $id;
            }
        }
        return $clean;
    }
}
