<?php

namespace Osiset\ShopifyApp\Objects\Values;

use Assert\Assert;
use Assert\AssertionFailedException;
use Assert\InvalidArgumentException;
use Carbon\Exceptions\InvalidFormatException;
use Funeralzone\ValueObjects\Scalars\StringTrait;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Osiset\ShopifyApp\Contracts\Objects\Values\SessionToken as SessionTokenValue;
use Osiset\ShopifyApp\Contracts\Objects\Values\ShopDomain as ShopDomainValue;
use Osiset\ShopifyApp\Exceptions\InvalidShopDomainException;
use Osiset\ShopifyApp\Objects\Enums\SessionTokenSource;
use Osiset\ShopifyApp\Util;

/**
 * Value object for a session token (JWT).
 */
final class SessionToken implements SessionTokenValue
{
    use StringTrait;

    /**
     * The regex for the format of the JWT.
     *
     * @var string
     */
    public const TOKEN_FORMAT = '/^eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9\.[A-Za-z0-9\-\_=]+\.[A-Za-z0-9\-\_\=]*$/';

    /**
     * Message for malformed token.
     *
     * @var string
     */
    public const EXCEPTION_MALFORMED = 'Session token is malformed.';

    /**
     * Message for invalid token.
     *
     * @var string
     */
    public const EXCEPTION_INVALID = 'Session token is invalid.';

    /**
     * Message for expired token.
     *
     * @var string
     */
    public const EXCEPTION_EXPIRED = 'Session token has expired.';

    /**
     * Time added to the expiration time, extends the validity period of a session token
     *
     * @var int
     */
    public const LEEWAY_SECONDS = 10;

    /**
     * Token parts.
     *
     * @var array
     */
    protected $parts;

    /**
     * Issuer.
     *
     * @var string
     */
    protected $iss;

    /**
     * Destination identity.
     *
     * @var string
     */
    protected $dest;

    /**
     * Audience.
     *
     * @var string
     */
    protected $aud;

    /**
     * Subject.
     *
     * @var string
     */
    protected $sub;

    /**
     * Expiration.
     *
     * @var Carbon
     */
    protected $exp;

    /**
     * Not before.
     *
     * @var Carbon
     */
    protected $nbf;

    /**
     * Issued at.
     *
     * @var Carbon
     */
    protected $iat;

    /**
     * JWT identity.
     *
     * @var string
     */
    protected $jti;

    /**
     * Session identity.
     *
     * @var SessionId
     */
    protected $sid;

    /**
     * The shop domain parsed from destination.
     *
     * @var ShopDomainValue
     */
    protected $shopDomain;

    /**
     * Shopify has multiple session tokens, slightly differing in format.
     *
     * @var string
     */
    protected $tokenSource = SessionTokenSource::APP;

    /**
     * Constructor.
     *
     * @param string $token The JWT.
     * @param bool $verifyToken Should the token be verified? Use false to only decode the token.
     *
     * @throws AssertionFailedException
     */
    public function __construct(string $token, bool $verifyToken = true)
    {
        // Confirm token formatting and decode the token
        $this->string = $token;
        $this->decodeToken();

        if ($verifyToken) {
            // Confirm token signature, validity, and expiration
            $this->verifySignature();
            $this->verifyValidity();
            $this->verifyExpiration();
        }
    }

    /**
     * Decode and validate the formatting of the token.
     *
     * @throws AssertionFailedException If token is malformed.
     *
     * @return void
     */
    protected function decodeToken(): void
    {
        // Confirm token formatting
        Assert::that($this->string)->regex(self::TOKEN_FORMAT, self::EXCEPTION_MALFORMED);

        // Decode the token
        $this->parts = explode('.', $this->string);
        $body = json_decode(Util::base64UrlDecode($this->parts[1]), true);

        // Confirm token is not malformed, the signature is not verified yet so nothing can be assumed
        Assert::that($body)->isArray(self::EXCEPTION_MALFORMED);
        Assert::thatAll([
            $body['dest'] ?? null,
            $body['aud'] ?? null,
            $body['jti'] ?? null,
            $body['iss'] ?? '',
            $body['sub'] ?? '',
            $body['sid'] ?? '',
        ])->string(self::EXCEPTION_MALFORMED);
        Assert::thatAll([
            $body['exp'] ?? null,
            $body['nbf'] ?? null,
            $body['iat'] ?? null,
        ])->integer(self::EXCEPTION_MALFORMED);

        $this->tokenSource = $this->determineTokenSource($body);

        // Format the values
        $this->iss = $body['iss'] ?? '';
        $this->dest = $body['dest'];
        $this->aud = $body['aud'];
        $this->sub = $body['sub'] ?? '';
        $this->jti = $body['jti'];
        $this->sid = SessionId::fromNative($body['sid'] ?? '');

        try {
            $this->exp = new Carbon($body['exp']);
            $this->nbf = new Carbon($body['nbf']);
            $this->iat = new Carbon($body['iat']);

            // Parse the shop domain from the destination
            $host = $this->findHost($body['dest']);
            $this->shopDomain = NullableShopDomain::fromNative($host);
        } catch (InvalidFormatException|InvalidShopDomainException $e) {
            // Timestamp out of range or not a shop domain
            throw new InvalidArgumentException(self::EXCEPTION_MALFORMED, 0);
        }
    }

    /**
     * Get the shop domain.
     *
     * @return ShopDomainValue
     */
    public function getShopDomain(): ShopDomainValue
    {
        return $this->shopDomain;
    }

    /**
     * Get the session ID.
     *
     * @return SessionId
     */
    public function getSessionId(): SessionId
    {
        return $this->sid;
    }

    /**
     * Get the expiration time of the token.
     *
     * @return Carbon
     */
    public function getExpiration(): Carbon
    {
        return $this->exp;
    }

    /**
     * Get the time before which the token must not be accepted for processing.
     *
     * @return \Illuminate\Support\Carbon
     */
    public function getNotBefore(): Carbon
    {
        return $this->nbf;
    }

    /**
     * Get the time at which the token was issued.
     *
     * @return \Illuminate\Support\Carbon
     */
    public function getIssuedAt(): Carbon
    {
        return $this->iat;
    }

    /**
     * Get the issuer of the token.
     *
     * @return string
     */
    public function getIssuer(): string
    {
        return $this->iss;
    }

    /**
     * Get the destination identity string of the token.
     *
     * @return string
     */
    public function getDestination(): string
    {
        return $this->dest;
    }

    /**
     * Get the audience of the token.
     *
     * @return string
     */
    public function getAudience(): string
    {
        return $this->aud;
    }

    /**
     * Get the subject of the token.
     *
     * @return string
     */
    public function getSubject(): string
    {
        return $this->sub;
    }

    /**
     * Get the JWT id of the token.
     *
     * @return string
     */
    public function getTokenId(): string
    {
        return $this->jti;
    }

    /**
     * Is this an embedded admin session token, issued to a merchant's staff member?
     *
     * @return bool
     */
    public function isFromAdmin(): bool
    {
        return $this->tokenSource === SessionTokenSource::APP;
    }

    /**
     * Is this a checkout or customer account UI extension session token, issued to a buyer?
     * These must never be treated as a merchant session.
     *
     * @return bool
     */
    public function isFromExtension(): bool
    {
        return $this->tokenSource === SessionTokenSource::CHECKOUT_EXTENSION;
    }

    /**
     * Get the extended expiration time with leeway of the token.
     *
     * @return Carbon
     */
    public function getLeewayExpiration(): Carbon
    {
        return (new Carbon($this->exp))->addSeconds(self::LEEWAY_SECONDS);
    }

    /**
     * Get the extended not before time with leeway of the token.
     *
     * @return Carbon
     */
    public function getLeewayNotBefore(): Carbon
    {
        return (new Carbon($this->nbf))->subSeconds(self::LEEWAY_SECONDS);
    }

    /**
     * Get the extended issued at time with leeway of the token.
     *
     * @return Carbon
     */
    public function getLeewayIssuedAt(): Carbon
    {
        return (new Carbon($this->iat))->subSeconds(self::LEEWAY_SECONDS);
    }

    /**
     * Checks the validity of the signature sent with the token.
     *
     * @throws AssertionFailedException If signature does not match.
     *
     * @return void
     */
    protected function verifySignature(): void
    {
        // Get the token without the signature present
        $partsCopy = $this->parts;
        $signature = Hmac::fromNative(array_pop($partsCopy));
        $tokenWithoutSignature = implode('.', $partsCopy);

        // Create a local HMAC
        $valid = Util::verifyWithApiSecrets(function ($secret) use ($tokenWithoutSignature, $signature) {
            $hmac = Util::createHmac(['data' => $tokenWithoutSignature, 'raw' => true], $secret);
            $encodedHmac = Hmac::fromNative(Util::base64UrlEncode($hmac->toNative()));

            return $signature->isSame($encodedHmac);
        }, $this->shopDomain);

        Assert::that($valid)->true();
    }

    /**
     * Checks the token to ensure the issuer and audience matches.
     *
     * @throws AssertionFailedException If invalid token.
     *
     * @return void
     */
    protected function verifyValidity(): void
    {
        if ($this->tokenSource === SessionTokenSource::APP) {
            Assert::that($this->iss)->contains($this->dest, self::EXCEPTION_INVALID);
        }

        Assert::that($this->aud)->eq(Util::getShopifyConfig('api_key', $this->getShopDomain()), self::EXCEPTION_INVALID);
    }

    /**
     * Checks the token to ensure its not expired.
     *
     * @throws AssertionFailedException If token is expired.
     *
     * @return void
     */
    protected function verifyExpiration(): void
    {
        $now = Carbon::now();
        Assert::thatAll([
            $now->greaterThan($this->getLeewayExpiration()),
            $now->lessThan($this->getLeewayNotBefore()),
            $now->lessThan($this->getLeewayIssuedAt()),
        ])->false(self::EXCEPTION_EXPIRED);
    }

    protected function determineTokenSource(array $body): int
    {
        if (!isset($body['sid'])) {
            return SessionTokenSource::CHECKOUT_EXTENSION;
        }

        return SessionTokenSource::APP;
    }

    protected function findHost(string $destination): ?string
    {
        return Str::startsWith($destination, 'https')
            ? parse_url($destination, PHP_URL_HOST)
            : $destination;
    }
}
