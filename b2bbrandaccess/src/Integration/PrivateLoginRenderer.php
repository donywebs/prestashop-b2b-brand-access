<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;

/** Fixed view fed by native CustomerLoginForm data; no theme hooks or Smarty pipeline. */
final class PrivateLoginRenderer
{
    public function render(array $form,string $action,string $csrf): string
    {
        $data=$this->viewData($form,$action,$csrf);$email=$data['email'];$hasErrors=$data['has_errors'];
        $escape=static fn(string $value):string=>htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $template=file_get_contents(__DIR__.'/../../views/templates/front/login.html');
        if ($template===false) { throw new \RuntimeException('Private view missing'); }
        return strtr($template,[
            '%%ACTION%%'=>$escape($action),'%%EMAIL%%'=>$escape($email),'%%CSRF%%'=>$escape($csrf),
            '%%ERROR%%'=>$hasErrors?'<p class="error" id="login-error" role="alert">Accesso non riuscito. Verifica le credenziali oppure contatta il tuo referente.</p>':'',
            '%%DESCRIBEDBY%%'=>$hasErrors?' aria-describedby="login-error"':'',
        ]);
    }
    public function viewData(array $form,string $action,string $csrf): array
    {
        $email=$form['formFields']['email']['value']??'';
        if (!isset($form['formFields']['email'],$form['formFields']['password'])
            || !is_string($email) || !is_array($form['errors']??null)
            || !preg_match('/\A[a-f0-9]{64}\z/',$csrf)
            || parse_url($action,PHP_URL_SCHEME)!=='https' || !parse_url($action,PHP_URL_HOST)
            || preg_match('/[\r\n]/',$action)) {
            throw new \UnexpectedValueException('Invalid native login form');
        }
        $hasErrors=false;
        foreach ($form['errors'] as $errors) {
            if (!is_array($errors)) { throw new \UnexpectedValueException('Invalid native errors'); }
            $hasErrors=$hasErrors || $errors!==[];
        }
        return ['email'=>$email,'action'=>$action,'csrf'=>$csrf,'has_errors'=>$hasErrors];
    }

}
