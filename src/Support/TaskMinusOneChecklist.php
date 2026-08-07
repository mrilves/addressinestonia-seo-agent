<?php

namespace AddressInEstoniaSEOAgent\Support;

use AddressInEstoniaSEOAgent\Contracts\TaskMinusOneChecklistInterface;

final class TaskMinusOneChecklist implements TaskMinusOneChecklistInterface
{
    public function sections(): array
    {
        return [
            [
                'title' => 'Tracking objective',
                'note' => 'Verify that revenue-critical tracking is reliable enough to support Phase 0 analytics cleanup and later reporting.',
                'items' => [
                    'Task -1 is a pass/fail gate.',
                    'If this checklist is not satisfied, the SEO / LLM Growth Agent remains parked.',
                ],
            ],
            [
                'title' => 'Required evidence fields',
                'items' => [
                    'source system',
                    'event name',
                    'page or action',
                    'timestamp',
                    'order or session identifier, if available',
                    'currency, if relevant',
                    'screenshot or export',
                    'notes on gaps or ambiguity',
                ],
            ],
            [
                'title' => 'GA4 events to verify',
                'items' => [
                    'page_view',
                    'pricing_page_view',
                    'package_select_click',
                    'checkout_started',
                    'purchase',
                    'contact_form_submit',
                    'contact_click',
                ],
            ],
            [
                'title' => 'WooCommerce order checks',
                'items' => [
                    'paid orders are visible',
                    'order status is clear',
                    'order timestamps are present',
                    'order value is present',
                    'currency is present',
                    'the order can be matched to a GA4 purchase event when possible',
                ],
            ],
            [
                'title' => 'PayPal payment checks',
                'items' => [
                    'captured or completed payments are visible',
                    'payment timestamps are present',
                    'payment values are present',
                    'currency is present',
                    'payment status is clear',
                    'the payment can be matched to a WooCommerce order when possible',
                ],
            ],
            [
                'title' => 'Attribution and journey checks',
                'items' => [
                    'source / medium attribution is visible and stable enough for reporting',
                    'landing page can be identified and grouped by intent',
                    'country and device breakdowns are available',
                    'pricing page movement can be observed',
                    'checkout started events are reliable enough to support analysis',
                    'purchase completed events are the highest-confidence event in the chain',
                    'revenue and currency are interpretable',
                ],
            ],
            [
                'title' => 'Thresholds and fallback',
                'items' => [
                    '95-100% GA4 purchase match against WooCommerce / PayPal paid orders = pass',
                    '90-95% = acceptable with warning',
                    'below 90% = fail for revenue scoring',
                    'fallback only if pricing_page_view, package_select_click, checkout_started, and contact actions are reliable',
                ],
            ],
            [
                'title' => 'Reconciliation rules',
                'items' => [
                    'use GA4 purchase events, WooCommerce paid orders, and PayPal paid payments as the reference set',
                    'check a rolling 7-day reconciliation window',
                    'avoid partial-day comparisons unless clearly labelled',
                    'document time zone and freshness gaps',
                ],
            ],
        ];
    }

    public function passThreshold(): string
    {
        return '95-100% GA4 purchase match against WooCommerce / PayPal paid orders = pass; 90-95% = acceptable with warning; below 90% = fail for revenue scoring.';
    }

    public function fallbackRule(): string
    {
        return 'Fallback metrics are allowed only if pricing_page_view, package_select_click, checkout_started, and contact actions are reliable.';
    }
}
