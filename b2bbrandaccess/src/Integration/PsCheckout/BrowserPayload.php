<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration\PsCheckout;
use Trep\B2BBrandAccess\Security\CartAuthorizationDenied;

/** Payload boundary for the audited 9.5.5.3 browser endpoints. Not webhook authentication. */
final class BrowserPayload
{
    public function read(string $route,string $method,string $raw): array
    {
        if ($method!=='POST' || !in_array($route,['create','check','validate'],true)
            || strlen($raw)>16384) { $this->deny(); }
        try { $object=json_decode($raw,false,16,JSON_THROW_ON_ERROR); }
        catch (\JsonException $error) { $this->deny(); }
        if (!$object instanceof \stdClass) { $this->deny(); }
        $data=(array)$object;
        $allowed=match($route){
            'create'=>['fundingSource','isCardFields','isExpressCheckout','vault','favorite','metadataId'],
            'check'=>['orderID','fundingSource','isExpressCheckout','isHostedFields'],
            'validate'=>['orderID','payerID','fundingSource','paypalFundingSource','isExpressCheckout','isExpressCheckoutFromCart','isHostedFields','isHostedFieldsFromCart'],
        };
        if (array_diff(array_keys($data),$allowed)) { $this->deny(); }
        foreach (['isCardFields','isExpressCheckout','isExpressCheckoutFromCart','isHostedFields','isHostedFieldsFromCart','vault','favorite'] as $field) {
            if (array_key_exists($field,$data) && !is_bool($data[$field])) { $this->deny(); }
        }
        // Product insertion, guest/express checkout, stored instruments and PUI need separate review.
        foreach (['isExpressCheckout','isExpressCheckoutFromCart','vault','favorite'] as $field) {
            if (($data[$field]??false)!==false) { $this->deny(); }
        }
        foreach (['fundingSource','paypalFundingSource'] as $field) {
            if (array_key_exists($field,$data) && !in_array($data[$field],['paypal','card'],true)) { $this->deny(); }
        }
        if (isset($data['fundingSource'],$data['paypalFundingSource']) && $data['fundingSource']!==$data['paypalFundingSource']) { $this->deny(); }
        if (isset($data['isHostedFields'],$data['isHostedFieldsFromCart']) && $data['isHostedFields']!==$data['isHostedFieldsFromCart']) { $this->deny(); }
        if ($route!=='create' && (!is_string($data['orderID']??null) || !preg_match('/\A[A-Z0-9]{1,64}\z/',$data['orderID']))) { $this->deny(); }
        if (array_key_exists('payerID',$data) && (!is_string($data['payerID']) || !preg_match('/\A[A-Z0-9]{1,64}\z/',$data['payerID']))) { $this->deny(); }
        if (array_key_exists('metadataId',$data) && (!is_string($data['metadataId']) || !preg_match('/\A[a-zA-Z0-9_-]{1,128}\z/',$data['metadataId']))) { $this->deny(); }
        return $data;
    }
    private function deny(): never {throw new CartAuthorizationDenied('Payment request unavailable');}
}
