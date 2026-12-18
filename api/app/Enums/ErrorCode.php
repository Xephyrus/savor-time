<?php

declare(strict_types=1);

namespace App\Enums;

enum ErrorCode: int
{
    case Success = 0;
    case BadRequest = 40000;
    case Unauthenticated = 40100;
    case Forbidden = 40300;
    case NotFound = 40400;
    case MethodNotAllowed = 40500;
    case ValidationFailed = 42200;
    case TooManyRequests = 42900;
    case InternalError = 50000;
    case WechatNotConfigured = 50320;
    case WechatAuthFailed = 40120;
    case InvalidRefreshToken = 40130;
    case StoreUnavailable = 40410;
    case TableNotFound = 40420;
    case SkuUnavailable = 42210;
    case IdempotencyInProgress = 40910;
    case TableOccupied = 40920;
    case TableUnavailable = 40921;
    case OutOfStock = 40930;
    case OrderCannotCancel = 40940;
    case InvalidOrderTransition = 40950;
    case CartEmpty = 42220;
    case OrderNotPayable = 40960;
    case OrderExpired = 40961;
    case PaymentNotificationInvalid = 40030;
    case PaymentGatewayError = 50210;
    case WechatPayNotConfigured = 50330;
    case InvalidCredentials = 40110;
    case TableCannotClean = 40922;
    case CategoryNotFound = 40430;
    case CategoryHasDishes = 40970;
    case LastSkuCannotDelete = 40971;
    case OrderNotRefundable = 40980;
    case RefundApplicationExists = 40981;
    case LastOwnerRequired = 40990;
    case TableNotOccupied = 40923;
    case TableMergeNotAllowed = 40924;
    case OrderNotReadyToComplete = 40952;
    case PickupCodeInvalid = 40953;
    case CouponInvalid = 42230;
    case CouponNotApplicable = 42231;
    case CouponExhausted = 42232;
    case CouponClaimLimit = 42233;
    case CouponHasClaims = 40991;
    case InsufficientPoints = 42240;
    case InsufficientStoredValue = 42250;

    public function httpStatus(): int
    {
        return match ($this) {
            self::Success => 200,
            self::BadRequest => 400,
            self::Unauthenticated, self::WechatAuthFailed, self::InvalidRefreshToken, self::InvalidCredentials => 401,
            self::Forbidden => 403,
            self::NotFound, self::StoreUnavailable, self::TableNotFound, self::CategoryNotFound => 404,
            self::MethodNotAllowed => 405,
            self::IdempotencyInProgress, self::TableOccupied, self::TableUnavailable, self::OutOfStock,
            self::OrderCannotCancel, self::InvalidOrderTransition, self::OrderNotPayable, self::OrderExpired,
            self::TableCannotClean, self::CategoryHasDishes, self::LastSkuCannotDelete, self::OrderNotRefundable,
            self::LastOwnerRequired, self::TableNotOccupied, self::TableMergeNotAllowed, self::CouponHasClaims,
            self::RefundApplicationExists => 409,
            self::OrderNotReadyToComplete, self::PickupCodeInvalid => 409,
            self::ValidationFailed, self::SkuUnavailable, self::CartEmpty, self::CouponInvalid,
            self::CouponNotApplicable, self::CouponExhausted, self::CouponClaimLimit => 422,
            self::InsufficientPoints => 422,
            self::InsufficientStoredValue => 422,
            self::TooManyRequests => 429,
            self::InternalError => 500,
            self::PaymentGatewayError => 502,
            self::WechatNotConfigured, self::WechatPayNotConfigured => 503,
            self::PaymentNotificationInvalid => 400,
        };
    }

    public function message(): string
    {
        return match ($this) {
            self::Success => '请求成功',
            self::BadRequest => '请求参数有误',
            self::Unauthenticated => '请先登录',
            self::Forbidden => '无权访问该资源',
            self::NotFound => '请求的资源不存在',
            self::MethodNotAllowed => '请求方法不被允许',
            self::ValidationFailed => '请求参数校验失败',
            self::TooManyRequests => '请求过于频繁，请稍后重试',
            self::InternalError => '服务暂时不可用，请稍后重试',
            self::WechatNotConfigured => '微信登录尚未配置',
            self::WechatAuthFailed => '微信登录失败，请重试',
            self::InvalidRefreshToken => '登录已失效，请重新登录',
            self::StoreUnavailable => '门店不存在或已停业',
            self::TableNotFound => '桌台不存在或桌码无效',
            self::SkuUnavailable => '菜品已下架或售罄',
            self::IdempotencyInProgress => '订单正在处理中，请稍后重试',
            self::TableOccupied => '桌台已被占用',
            self::TableUnavailable => '桌台暂不可用',
            self::OutOfStock => '库存不足，请调整数量',
            self::OrderCannotCancel => '当前订单不可取消',
            self::InvalidOrderTransition => '订单状态已变化，请刷新后重试',
            self::CartEmpty => '购物车为空，请先选择商品',
            self::OrderNotPayable => '当前订单不可支付',
            self::OrderExpired => '订单已超过支付时限',
            self::PaymentNotificationInvalid => '支付通知校验失败',
            self::PaymentGatewayError => '支付服务暂时不可用，请稍后重试',
            self::WechatPayNotConfigured => '微信支付尚未配置',
            self::InvalidCredentials => '邮箱或密码错误',
            self::TableCannotClean => '占用中的桌台不能直接清台',
            self::CategoryNotFound => '菜品分类不存在或不属于当前门店',
            self::CategoryHasDishes => '分类下还有菜品，无法删除',
            self::LastSkuCannotDelete => '菜品至少需要保留一个规格',
            self::OrderNotRefundable => '当前订单不可退款',
            self::RefundApplicationExists => '该订单已有退款申请，请勿重复提交',
            self::LastOwnerRequired => '门店至少需要保留一名启用中的所有者',
            self::TableNotOccupied => '桌台当前没有可操作的订单',
            self::TableMergeNotAllowed => '并台目标需要是已开台且尚未下单的桌台',
            self::OrderNotReadyToComplete => '订单尚未出餐，暂不可核销取餐码',
            self::PickupCodeInvalid => '取餐码不正确，请核对后重试',
            self::CouponInvalid => '优惠券不可用或已使用',
            self::CouponNotApplicable => '订单金额未达到优惠券使用门槛',
            self::CouponExhausted => '优惠券已领完',
            self::CouponClaimLimit => '已达到该优惠券的领取上限',
            self::CouponHasClaims => '优惠券已有领取记录，请改为停用',
            self::InsufficientPoints => '积分不足或超过本单可用积分',
            self::InsufficientStoredValue => '储值余额不足或超过本单可用余额',
        };
    }

    public static function fromHttpStatus(int $status): self
    {
        return match ($status) {
            401 => self::Unauthenticated,
            403 => self::Forbidden,
            404 => self::NotFound,
            405 => self::MethodNotAllowed,
            422 => self::ValidationFailed,
            429 => self::TooManyRequests,
            default => $status >= 500 ? self::InternalError : self::BadRequest,
        };
    }
}
