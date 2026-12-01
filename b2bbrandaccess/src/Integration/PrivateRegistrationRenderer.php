<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;

/** Small catalog-free Hummingbird styled view; never executes theme/module widgets. */
final class PrivateRegistrationRenderer
{
    public function form(array $form,string $action,string $loginUrl,string $themeCss): string
    {
        if (!is_array($form['formFields']??null) || !is_array($form['errors']??null)) {
            throw new \UnexpectedValueException('Invalid registration form data');
        }
        $e=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='';
        foreach ($form['errors']['']??[] as $error) { $html.='<p class="alert alert-danger" role="alert">'.$e($error).'</p>'; }
        foreach ($form['formFields'] as $field) {
            if (!is_array($field) || !is_string($field['name']??null) || !is_string($field['type']??null)) {
                throw new \UnexpectedValueException('Invalid registration field');
            }
            $name=$field['name'];$type=$field['type'];$id='b2b-register-'.preg_replace('/[^a-z0-9_-]/i','-', $name);
            // Never reflect a password value after a rejected submission.
            $value=$type==='password'?'':($field['value']??'');$label=$e($field['label']??$name);$required=!empty($field['required'])?' required':'';
            $errors=is_array($field['errors']??null)?$field['errors']:[];
            if ($type==='hidden') { $html.='<input type="hidden" name="'.$e($name).'" value="'.$e($value).'">';continue; }
            $html.='<div class="mb-3"><label class="form-label" for="'.$e($id).'">'.$label
                .($required?' <span aria-hidden="true">*</span>':'').'</label>';
            if ($type==='select') {
                $html.='<select class="form-select" name="'.$e($name).'" id="'.$e($id).'"'.$required.'><option value="">Seleziona</option>';
                $values=is_array($field['availableValues']??null)?$field['availableValues']:[];
                foreach ($values as $key=>$option) {
                    $selected=(string)$key===(string)$value?' selected':'';
                    $html.='<option value="'.$e($key).'"'.$selected.'>'.$e($option).'</option>';
                }
                $html.='</select>';
            } else {
                $safeType=in_array($type,['text','email','password','tel'],true)?$type:'text';
                $autocomplete=$e($field['autocomplete']??'');$max=(int)($field['maxLength']??0);
                $html.='<input class="form-control" type="'.$safeType.'" name="'.$e($name).'" id="'.$e($id).'" value="'.$e($value).'"'
                    .($autocomplete!==''?' autocomplete="'.$autocomplete.'"':'').($max>0?' maxlength="'.$max.'"':'').$required.'>';
            }
            foreach ($errors as $error) { $html.='<div class="text-danger small" role="alert">'.$e($error).'</div>'; }
            $html.='</div>';
        }
        return $this->shell($themeCss,'<h1 class="h2 mb-2">Richiedi un account rivenditore</h1>'
            .'<p class="mb-4">Dopo la verifica dei dati, il negozio abiliterà il tuo accesso e i marchi autorizzati.</p>'
            .$html.'<button class="btn btn-primary w-100" type="submit" name="submitCreate" value="1">Invia richiesta</button>',
            $action,$loginUrl);
    }

    public function success(string $themeCss,string $loginUrl): string
    {
        return $this->shell($themeCss,'<h1 class="h2">Richiesta ricevuta</h1><p>Verificheremo i dati aziendali e ti comunicheremo quando l’accesso sarà abilitato.</p>',null,$loginUrl);
    }

    private function shell(string $themeCss,string $content,?string $action,string $loginUrl): string
    {
        foreach ([$themeCss,$loginUrl] as $url) {
            if (!is_string($url) || parse_url($url,PHP_URL_SCHEME)!=='https' || !parse_url($url,PHP_URL_HOST) || preg_match('/[\r\n]/',$url)) {
                throw new \UnexpectedValueException('Invalid registration view URL');
            }
        }
        $e=static fn(string $v):string=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        return '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<meta name="robots" content="noindex,nofollow,noarchive"><title>Richiesta account rivenditore</title><link rel="stylesheet" href="'.$e($themeCss).'">'
            .'<style>body{background:#f5f6f7}.b2b-register{max-width:44rem;margin:3rem auto;padding:2rem;background:#fff;border-radius:.5rem}.b2b-register .form-label{font-weight:600}</style>'
            .'</head><body><main class="container b2b-register"><a class="d-inline-block mb-4" href="'.$e($loginUrl).'">Portale B2B · Area rivenditori</a>'
            .($action!==null?'<form method="post" action="'.$e($action).'" autocomplete="on">':'')
            .$content.($action!==null?'</form>':'').'<p class="mt-4 mb-0">Hai già un account? <a href="'.$e($loginUrl).'">Accedi</a></p></main></body></html>';
    }
}
