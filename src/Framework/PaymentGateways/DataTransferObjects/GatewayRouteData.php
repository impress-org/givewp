<?php

namespace Give\Framework\PaymentGateways\DataTransferObjects;

/**
 * Class GatewayRouteData
 * @since      2.18.0
 * @since 2.23.1 Make class final to avoid unsafe usage of `new static()`.
 */
final class GatewayRouteData
{
    /**
     * @var string
     */
    public $gatewayId;
    /**
     * @var string
     */
    public $gatewayMethod;
    /**
     * @var array
     */
    public $queryParams;
    /**
     * @var string|null
     */
    public $routeSignature;
    /**
     * @var string|null
     */
    public $routeSignatureId;
    /**
     * @var string|null
     */
    public $routeSignatureExpiration;
    /**
     * Keys of the query args the signature covers.
     *
     * @since 4.16.8
     * @var string[]
     */
    public $routeSignatureArgKeys = [];

    /**
     * Query args the route framework itself sets. A gateway arg with one of these names would be
     * overwritten on the URL and excluded from queryParams on the way back, so a signature covering
     * it could never validate.
     *
     * @since 4.16.8
     */
    const ROUTE_PARAMS = [
        'give-listener',
        'give-gateway-id',
        'give-gateway-method',
        'give-route-signature',
        'give-route-signature-id',
        'give-route-signature-expiration',
        'give-route-signature-args',
    ];

    /**
     * Convert data from request into DTO
     *
     * @since 4.21.0.2 read the route signature values only when they are strings
     * @since 4.16.8 add routeSignatureArgKeys
     * @since 2.19.5 add routeSignatureExpiration
     * @since 2.19.4 add give-route-signature-id
     * @since 2.18.0
     *
     * @return self
     */
    public static function fromRequest(array $request)
    {
        $self = new static();

        $self->gatewayId = $request['give-gateway-id'];
        $self->gatewayMethod = $request['give-gateway-method'];
        $self->routeSignature = self::stringValue($request, 'give-route-signature');
        $self->routeSignatureId = self::stringValue($request, 'give-route-signature-id');
        $self->routeSignatureExpiration = self::stringValue($request, 'give-route-signature-expiration');
        $signatureArgs = self::stringValue($request, 'give-route-signature-args');
        $self->routeSignatureArgKeys = empty($signatureArgs) ? [] : explode(',', $signatureArgs);

        $self->queryParams = array_diff_key($request, array_flip(self::ROUTE_PARAMS));

        return $self;
    }

    /**
     * A request value that is not a string, such as one sent as an array, is treated as missing.
     *
     * @since 4.21.0.2
     */
    private static function stringValue(array $request, string $key): ?string
    {
        return isset($request[$key]) && is_string($request[$key]) ? $request[$key] : null;
    }
}
