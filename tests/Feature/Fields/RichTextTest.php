<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\RichText;
use WebtopUs\Admin\Tests\Fixtures\Article;
use WebtopUs\Admin\Tests\Fixtures\ImageRichTextProductResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\Product;
use WebtopUs\Admin\Tests\Fixtures\RichTextProductResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(Product::class, OpenPolicy::class);
    Admin::resources([RichTextProductResource::class]);
    actingAs(User::named('editor'), 'admin');
});

it('keeps the formatting the editor produces', function () {
    $html = '<h2>Title</h2><p><strong>Bold</strong> <em>italic</em> <u>under</u> <s>gone</s> <code>x</code></p>'
        .'<ul><li><p>One</p></li></ul><ol start="3"><li><p>Three</p></li></ol>'
        .'<blockquote><p>Quote</p></blockquote><pre><code>code</code></pre><hr />'
        .'<p><a href="https://example.com">site</a> <a href="mailto:sam@example.test">mail</a> <a href="/about">about</a></p>';

    expect(RichText::sanitize($html))
        ->toContain('<h2>Title</h2>')
        ->toContain('<strong>Bold</strong>')
        ->toContain('<ol start="3">')
        ->toContain('<a href="https://example.com">site</a>')
        ->toContain('<a href="mailto:sam&#64;example.test">mail</a>')
        ->toContain('<a href="/about">about</a>')
        ->toContain('<pre><code>code</code></pre>');
});

it('removes markup that could run code or load content', function (string $html, string $unsafe) {
    expect(RichText::sanitize($html))->not->toContain($unsafe);
})->with([
    'script' => ['<p>Hi</p><script>alert(1)</script>', '<script'],
    'event handler' => ['<p onclick="alert(1)">Hi</p>', 'onclick'],
    'javascript link' => ['<p><a href="javascript:alert(1)">x</a></p>', 'javascript:'],
    'image' => ['<p>Hi<img src="https://example.com/x.png" onerror="alert(1)"></p>', '<img'],
    'iframe' => ['<p>Hi</p><iframe src="https://example.com"></iframe>', '<iframe'],
    'style attribute' => ['<p style="background:url(x)">Hi</p>', 'style'],
    'link target' => ['<p><a href="https://example.com" target="_blank">x</a></p>', 'target'],
]);

it('stores empty editor markup as null', function (mixed $value) {
    expect(RichText::sanitize($value))->toBeNull();
})->with(['empty paragraph' => '<p></p>', 'spaces' => '<p> &nbsp; </p>', 'empty string' => '', 'null' => null]);

it('sanitizes what is saved and what is sent back', function () {
    $response = postJson(route('admin.api.records.store', 'rich-products'), [
        'name' => 'Lamp',
        'in_stock' => true,
        'description' => '<p>Bright<script>alert(1)</script></p>',
    ])->assertCreated();

    expect(Product::query()->value('description'))->toBe('<p>Bright</p>');

    $product = Product::query()->firstOrFail();
    $product->forceFill(['description' => '<p onmouseover="alert(1)">Imported</p><script>alert(1)</script>'])->save();

    getJson(route('admin.api.records.show', ['rich-products', $product]))
        ->assertOk()
        ->assertJsonPath('data.fields.description', '<p>Imported</p>');

    expect($response->json('data.fields.description'))->toBe('<p>Bright</p>');
});

it('applies host rules such as required', function () {
    postJson(route('admin.api.records.store', 'rich-products'), ['name' => 'Lamp', 'in_stock' => true, 'description' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('description');
});

it('reports a missing required value rather than a type error', function () {
    $response = postJson(route('admin.api.records.store', 'rich-products'), ['name' => 'Lamp', 'in_stock' => true, 'description' => null])
        ->assertUnprocessable();

    expect($response->json('errors.description.0'))->toBe('The Description field is required.');
});

it('refuses values that are not text', function () {
    $product = Product::query()->create(['name' => 'Lamp', 'in_stock' => true]);

    putJson(route('admin.api.records.update', ['rich-products', $product]), ['name' => 'Lamp', 'in_stock' => true, 'description' => ['<p>x</p>']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('description');
});

it('sanitizes every locale of a translatable field', function () {
    config()->set('admin.content_locales', ['en' => 'English', 'hy' => 'Armenian']);
    $article = new Article;

    RichText::make('Summary')->translatable()->fill($article, ['en' => '<p>Hi<script>x</script></p>', 'hy' => '<p></p>']);

    expect($article->getAttribute('summary'))->toBe(['en' => '<p>Hi</p>']);
});

it('is hidden from the list by default and uses the rich text component', function () {
    $field = RichText::make('Body');

    expect($field->component())->toBe('rich-text')
        ->and($field->isVisibleOn(FieldContext::Index))->toBeFalse()
        ->and($field->isVisibleOn(FieldContext::Detail))->toBeTrue();
});

it('keeps the text of wrappers it removes, such as spans from pasted content', function () {
    expect(RichText::sanitize('<p>Bake <nobr>3-5 minutes</nobr> <span style="color:red">until</span> <font face="x">golden</font>.</p><div><p>Inside a div</p></div><table><tr><td>Cell</td></tr></table>'))
        ->toBe('<p>Bake 3-5 minutes until golden.</p><p>Inside a div</p>Cell');
});

it('keeps b and i as strong and em', function () {
    expect(RichText::sanitize('<p><b class="x">Bold</b> and <i>italic</i></p>'))->toBe('<p><strong>Bold</strong> and <em>italic</em></p>');
});

it('still drops elements whose content is code or embedded media', function (string $html) {
    expect(RichText::sanitize("<p>Keep</p>{$html}"))->toBe('<p>Keep</p>');
})->with(['<script>alert(1)</script>', '<style>p{color:red}</style>', '<iframe src="https://x.test">frame</iframe>', '<svg><text>t</text></svg>', '<textarea>secret</textarea>', '<blink>unknown</blink>']);

describe('images and extra attributes', function () {
    beforeEach(function () {
        Admin::resources([ImageRichTextProductResource::class]);
    });

    $stepHtml = '<h4 class="step-title">Step 1</h4>'
        .'<img class="w-100 lazyload" data-src="https://cdn.example.test/step.webp" src="/placeholder.png" alt="Soup" />'
        .'<p class="step">Boil the water.</p>';

    it('keeps images and the allowed attributes when saving and reading', function () use ($stepHtml) {
        $id = postJson(route('admin.api.records.store', 'image-rich-products'), ['name' => 'Soup', 'in_stock' => true, 'description' => $stepHtml])
            ->assertCreated()->json('data.id');

        expect(Product::query()->findOrFail($id)->getAttribute('description'))->toBe($stepHtml)
            ->and(getJson(route('admin.api.records.edit', ['image-rich-products', $id]))->json('data.fields.description'))->toBe($stepHtml);
    });

    it('still removes images and attributes from fields that do not allow them', function () use ($stepHtml) {
        expect(RichText::sanitize($stepHtml))->toBe('<h4>Step 1</h4><p>Boil the water.</p>');
    });

    it('removes attributes that are not allowed, and event handlers', function () {
        $field = RichText::make('Body')->allowImages()->allowAttributes(['p' => ['class']]);

        expect($field->sanitizeValue('<p class="a" id="b" onclick="x()">Hi</p><img src="/a.png" alt="A" class="c" onerror="x()" style="width:1px" />'))
            ->toBe('<p class="a">Hi</p><img src="/a.png" alt="A" />');
    });

    it('drops images with an unsafe or missing source', function (string $image) {
        $field = RichText::make('Body')->allowImages();

        expect($field->sanitizeValue("<p>Hi</p>{$image}"))->toBe('<p>Hi</p>');
    })->with(['<img src="javascript:alert(1)" />', '<img src="data:image/png;base64,AAAA" />', '<img alt="none" />']);

    it('counts an image alone as content', function () {
        expect(RichText::make('Body')->allowImages()->sanitizeValue('<img src="/a.png" />'))->toBe('<img src="/a.png" />');
    });

    it('sends the allow-list to the editor', function () {
        $field = collect(getJson(route('admin.api.resources.show', 'image-rich-products'))->json('data.fields'))->firstWhere('attribute', 'description');

        expect($field['meta'])->toBe(['editor' => 'tiptap', 'images' => true, 'fullHtml' => false, 'attributes' => ['h4' => ['class'], 'p' => ['class'], 'img' => ['class', 'data-src']]]);
    });

    it('refuses forbidden attributes and unknown elements', function (array $attributes) {
        RichText::make('Body')->allowAttributes($attributes);
    })->with([
        'event handler' => [['p' => ['onclick']]],
        'style' => [['p' => ['style']]],
        'srcset' => [['img' => ['srcset']]],
        'unknown element' => [['script' => ['src']]],
        'odd name' => [['p' => ['data src']]],
    ])->throws(InvalidArgumentException::class);
});

describe('editor choice', function () {
    it('uses tiptap by default and tells the browser', function () {
        $field = collect(getJson(route('admin.api.resources.show', 'rich-products'))->json('data.fields'))->firstWhere('attribute', 'description');

        expect($field['meta']['editor'])->toBe('tiptap');
    });

    it('uses the editor set in the config', function () {
        config()->set('admin.rich_text.editor', 'quill');

        expect(RichText::make('Body')->editorName())->toBe('quill')
            ->and(RichText::make('Body')->meta()['editor'])->toBe('quill');
    });

    it('lets a field choose its own editor over the config', function () {
        config()->set('admin.rich_text.editor', 'quill');

        expect(RichText::make('Body')->editor('suneditor')->editorName())->toBe('suneditor');
    });

    it('accepts the name of an editor a plugin registers', function () {
        expect(RichText::make('Body')->editor('my-editor-2')->editorName())->toBe('my-editor-2');
    });

    it('refuses editor names that are not lowercase letters, digits and hyphens', function (string $name) {
        RichText::make('Body')->editor($name);
    })->with(['Quill', 'sun editor', '../quill', '', '2quill'])->throws(InvalidArgumentException::class);

    it('refuses an invalid editor name in the config', function () {
        config()->set('admin.rich_text.editor', 'Sun Editor');

        RichText::make('Body')->editorName();
    })->throws(InvalidArgumentException::class);
});

describe('markup from the other editors', function () {
    it('keeps what Quill writes, without its code block language', function () {
        expect(RichText::sanitize('<p>Excerpt <em>italic</em> text<strong> BOLD</strong></p><ol><li>First</li></ol><pre data-language="plain">a &lt; b</pre>'))
            ->toBe('<p>Excerpt <em>italic</em> text<strong> BOLD</strong></p><ol><li>First</li></ol><pre>a &lt; b</pre>');
    });

    it('keeps the image from SunEditor\'s figure wrapper, without its size and data attributes', function () {
        $html = '<p>Notes</p><div class="se-component se-image-container __se__float-none"><figure style=""><img src="https://example.com/photo.jpg" alt="" width="auto" height="auto" data-se-size="auto,auto" data-se-file-name="photo.jpg" style=""></figure></div><hr class="__se__solid">';

        expect(RichText::make('Notes')->allowImages()->sanitizeValue($html))
            ->toBe('<p>Notes</p><img src="https://example.com/photo.jpg" alt /><hr />');
    });
});

describe('full html', function () {
    it('keeps styles, classes, figures, captions, navigation and link targets as they are', function () {
        $html = '<nav><ul><li><a href="#part-1">Part 1</a></li></ul></nav>'
            .'<h2 id="part-1" class="title">Part 1</h2>'
            .'<p><b>Bold</b> and <i>italic</i> <span style="color: red;">red</span></p>'
            .'<figure><img style="width: 50%; float: left;" src="https://example.com/photo.jpg" class="note-float-left" alt="Photo" /><figcaption>Caption</figcaption></figure>'
            .'<p><a href="https://example.com" target="_blank" rel="nofollow noopener">Link</a> <small>small</small></p>'
            .'<table><tbody><tr><td colspan="2">Cell</td></tr></tbody></table>';

        expect(RichText::make('Content')->fullHtml()->sanitizeValue($html))->toBe($html);
    });

    it('still removes scripts, event handlers, javascript links, frames and forms', function () {
        $html = '<p onclick="steal()">Text<img src="https://example.com/a.jpg" onerror="steal()" /></p>'
            .'<script>steal()</script><a href="javascript:steal()">Link</a><iframe src="https://example.com"></iframe>'
            .'<svg onload="steal()"></svg><form action="https://example.com"><input name="password" /></form>'
            .'<style>body { display: none; }</style><meta http-equiv="refresh" content="0;url=https://example.com" />';

        expect(RichText::make('Content')->fullHtml()->sanitizeValue($html))
            ->toBe('<p>Text<img src="https://example.com/a.jpg" /></p><a>Link</a>');
    });

    it('refuses images from data addresses', function () {
        expect(RichText::make('Content')->fullHtml()->sanitizeValue('<p>Text</p><img src="data:image/png;base64,AAAA" />'))->toBe('<p>Text</p>');
    });

    it('turns markup with no content into null', function () {
        expect(RichText::make('Content')->fullHtml()->sanitizeValue('<div><p><br></p></div>'))->toBeNull();
    });

    it('tells the editor to keep full html and offer images', function () {
        expect(RichText::make('Content')->editor('suneditor')->fullHtml()->meta())
            ->toEqual(['editor' => 'suneditor', 'images' => true, 'fullHtml' => true, 'attributes' => (object) []]);
    });

    it('cleans every translation on save', function () {
        $field = RichText::make('Content')->fullHtml()->translatable();
        $record = new class extends Model {};

        $field->fill($record, ['en' => '<p style="margin: 0;">One<script>x()</script></p>', 'ru' => '<b>Два</b>']);

        expect(json_decode($record->getAttributes()['content'], true))->toBe(['en' => '<p style="margin: 0;">One</p>', 'ru' => '<b>Два</b>']);
    });
});
