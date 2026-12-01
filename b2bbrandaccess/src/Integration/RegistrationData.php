<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;

/** Validated business fields collected by the public B2B registration form. */
final class RegistrationData
{
    /** @return array{country_id:int,vat_number:string,phone:string} */
    public static function normalize(mixed $countryId, mixed $vatNumber, mixed $phone, array $allowedCountryIds, int $italyCountryId): array
    {
        $country = filter_var($countryId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($country === false || !in_array($country, $allowedCountryIds, true)) {
            throw new \InvalidArgumentException('Select a valid country.');
        }
        if (!is_string($vatNumber) || !is_string($phone)) {
            throw new \InvalidArgumentException('Invalid business registration data.');
        }

        $vat = strtoupper((string) preg_replace('/[ .\-]/u', '', trim($vatNumber)));
        if ($country === $italyCountryId && !self::validItalianVat($vat)) {
            throw new \InvalidArgumentException('Enter an 11-digit Italian VAT number.');
        }
        if ($country !== $italyCountryId
            && !preg_match('/\A[A-Z0-9]{4,20}\z/D', $vat)) {
            throw new \InvalidArgumentException('Enter a valid VAT number.');
        }

        $normalizedPhone = trim($phone);
        if (strlen($normalizedPhone) > 32 || !preg_match('/\A\+?[0-9][0-9 ()\-.]{5,30}\z/D', $normalizedPhone)) {
            throw new \InvalidArgumentException('Enter a valid telephone number.');
        }

        return ['country_id' => $country, 'vat_number' => $vat, 'phone' => $normalizedPhone];
    }

    private static function validItalianVat(string $vat): bool
    {
        if (!preg_match('/\A[0-9]{11}\z/D', $vat)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 10; ++$i) {
            $digit = (int) $vat[$i];
            if (($i % 2) === 0) {
                $sum += $digit;
            } else {
                $doubled = $digit * 2;
                $sum += $doubled > 9 ? $doubled - 9 : $doubled;
            }
        }
        return ((10 - ($sum % 10)) % 10) === (int) $vat[10];
    }
}
