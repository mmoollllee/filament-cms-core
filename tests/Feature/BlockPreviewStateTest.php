<?php

/*
 * What a block's preview is drawn from: the state its fields give out — what a save
 * would store —, not the raw state, which is whatever the browser sent. Fields that
 * refuse a value (a media picker another tenant's file) refuse it for the preview too.
 */

use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Mmoollllee\Cms\Contracts\Tenant;
use Mmoollllee\Cms\Filament\Resources\Contents\Pages\EditContent;
use Mmoollllee\Cms\Support\Content\Blocks\BaseBuilderBlock;
use Mmoollllee\Cms\Support\Content\Blocks\BuilderBlockRegistry;
use Workbench\App\Models\Page;

it('draws a block\'s preview from its fields\' state, not from what the browser sent', function () {
    [, $project] = signInToProject();

    View::addNamespace('block-previews', dirname(__DIR__).'/Fixtures/BlockPreviews');
    app(BuilderBlockRegistry::class)->register(new class extends BaseBuilderBlock
    {
        public function key(): string
        {
            return 'reference';
        }

        public function make(?Tenant $tenant): Block
        {
            return Block::make('reference')
                ->preview('block-previews::reference')
                // Takes "own" and nothing else, as a picker takes its tenant's files.
                ->schema([TextInput::make('reference')->dehydrateStateUsing(fn (?string $state): ?string => $state === 'own' ? $state : null)]);
        }
    });

    $page = Page::query()->create([
        'tenant_id' => $project->id,
        'content_type' => 'default.page',
        'title' => 'Projektinfo',
        'path' => '/projektinfo',
        'blocks' => [['type' => 'section', 'data' => ['blocks' => [['type' => 'reference', 'data' => ['reference' => 'own']]]]]],
    ]);

    $editor = Livewire::test(EditContent::class, ['record' => $page->getRouteKey()])
        ->assertSeeHtml('<i data-preview="own"></i>');

    $section = array_key_first($editor->get('data.blocks'));
    $block = array_key_first($editor->get("data.blocks.{$section}.data.blocks"));

    $editor->set("data.blocks.{$section}.data.blocks.{$block}.data.reference", 'foreign')
        ->assertSeeHtml('<i data-preview="none"></i>')
        ->assertDontSeeHtml('data-preview="foreign"');
});
