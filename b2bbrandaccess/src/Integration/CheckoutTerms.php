<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;

use Trep\B2BBrandAccess\Security\CartAuthorizationDenied;

/** Read only the current shop's configured, active terms page. No CMS widgets execute. */
final class CheckoutTerms
{
    public function __construct(private readonly \PDO $db, private readonly string $prefix)
    {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $prefix)) { throw new \InvalidArgumentException('Invalid prefix'); }
    }
    public function read(int $shop, int $language, int $configured, array $query, string $method): array
    {
        $id=$query['id_cms']??null;
        if (!in_array($method,['GET','HEAD'],true) || $shop<1 || $language<1 || $configured<1
            || !is_string($id) || $id!==(string)$configured
            || array_diff(array_keys($query),['controller','id_cms','id_lang','content_only'])) {
            throw new CartAuthorizationDenied('Terms unavailable');
        }
        $sql='SELECT l.meta_title,l.content FROM '.$this->prefix.'cms c INNER JOIN '.$this->prefix.'cms_shop s ON s.id_cms=c.id_cms '
            .'INNER JOIN '.$this->prefix.'cms_lang l ON l.id_cms=c.id_cms AND l.id_shop=s.id_shop '
            .'WHERE c.id_cms=:cms AND s.id_shop=:shop AND l.id_lang=:lang AND c.active=1';
        $stmt=$this->db->prepare($sql);$stmt->execute(['cms'=>$configured,'shop'=>$shop,'lang'=>$language]);
        $row=$stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$row) { throw new CartAuthorizationDenied('Terms unavailable'); }
        // Render plain text with escaped Smarty output, never execute stored HTML or module widgets.
        $content=preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is','',(string)$row['content']);
        $content=preg_replace('~</?(p|div|br|li|h[1-6])\b[^>]*>~i',"\n",$content??'');
        return ['kind'=>'terms','products'=>[],'title'=>(string)$row['meta_title'],
            'content'=>trim(html_entity_decode(strip_tags($content??''),ENT_QUOTES|ENT_HTML5,'UTF-8'))];
    }
}
