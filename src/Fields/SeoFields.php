<?php

namespace Mmoollllee\Cms\Fields;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Mmoollllee\Cms\Contracts\HasSeoDefaults;
use Mmoollllee\Cms\Filament\Forms\MediaField;
use Mmoollllee\Cms\Support\Tenancy\CurrentTenant;

/**
 * SEO override fields (stored under `meta.*`). Wired into every content type by
 * default; central additions here (OG image, canonical, JSON-LD, …) reach all
 * projects on update, while each project stays free to re-wire or extend them.
 *
 * The title/description inputs show the frontend fallbacks as placeholders (what the
 * page uses when the override is empty), mirroring the tenant's SEO defaults — so an
 * empty field visibly means "inherit the default", and the right arrow key takes the
 * default over to edit it (`fallbackPlaceholder()`).
 *
 */
class SeoFields extends FieldKit
{
    protected function fields(): array
    {
        $tenant = app(CurrentTenant::class)->get();
        // The defaults the head falls back to, where the tenant knows them (the site layer's do).
        $defaults = $tenant instanceof HasSeoDefaults ? $tenant : null;

        return [
            'seo_title' => TextInput::make('meta.seo_title')
                ->label('SEO-Titel')
                ->maxLength(70)
                ->helperText('Überschreibt den Standard-Seitentitel in Suchergebnissen. Leer = Standard (siehe Platzhalter).')
                // Placeholder is the frontend's actual title composition, live from the
                // title field — same source (InheritsBranding) the layout renders with.
                ->fallbackPlaceholder(fn (Get $get): ?string => $defaults?->frontendTitleForValues($get('title'), $get('path'))),
            'seo_description' => Textarea::make('meta.seo_description')
                ->label('SEO-Beschreibung')
                ->rows(2)
                ->maxLength(200)
                ->columnSpanFull()
                // Placeholder mirrors the tenant's default SEO description used on the frontend.
                ->fallbackPlaceholder($defaults?->resolvedDefaultSeoDescription()),
            'og_image' => MediaField::image(
                'meta.og_image',
                legacyDirectory: $tenant ? "tenants/{$tenant->site_key}/seo" : null,
            )
                ->label('Social-Media-Bild (OG)')
                ->helperText('Bild für Link-Vorschauen (Facebook, LinkedIn, WhatsApp, …). Leer = Standardbild der Website-Einstellungen. Empfohlen: 1200×630.')
                ->columnSpanFull(),
            'noindex' => Toggle::make('meta.noindex')
                ->label('Von Suchmaschinen ausschließen (noindex)'),
        ];
    }
}
