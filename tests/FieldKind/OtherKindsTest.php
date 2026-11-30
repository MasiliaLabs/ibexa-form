<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\FieldKind;

use LogicException;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Masilia\IbexaFormBuilder\FieldKind\FileKind;
use Masilia\IbexaFormBuilder\FieldKind\HiddenKind;
use Masilia\IbexaFormBuilder\FieldKind\ParagraphKind;
use Masilia\IbexaFormBuilder\Tests\Support\ArrayConfigResolver;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class OtherKindsTest extends KindTestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        array_map(unlink(...), $this->files);
    }

    private function upload(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'ffb');
        self::assertIsString($path);
        file_put_contents($path, $content);
        $this->files[] = $path;

        return new UploadedFile($path, $name, null, null, true);
    }

    public function testAFileOfAnAllowedTypeAndSizeIsAccepted(): void
    {
        $kind = new FileKind(ArrayConfigResolver::settings());
        $field = new FormField('f', 'file', 's', 'CV');

        $form = $this->submit($kind, $field, $this->upload('cv.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"));

        self::assertTrue($form->isValid(), implode(', ', $this->errors($form)));
        $answer = $kind->toAnswer($form->get('f')->getData(), $field);
        self::assertSame('cv.pdf', $answer->value['name']);
        self::assertSame('application/pdf', $answer->value['type']);
        self::assertNull($answer->value['path']);
    }

    public function testAFileOfAnotherTypeIsRefused(): void
    {
        $form = $this->submit(new FileKind(ArrayConfigResolver::settings()), new FormField('f', 'file', 's', 'CV'), $this->upload('run.php', '<?php echo 1;'));

        self::assertFalse($form->isValid());
    }

    public function testAFileOverTheSizeOfTheQuestionOrOfTheSiteIsRefused(): void
    {
        $content = str_repeat('a', 2 * 1024 * 1024);

        // the editor lowers the size to 1 MB
        self::assertFalse($this->submit(new FileKind(ArrayConfigResolver::settings()), new FormField('f', 'file', 's', 'CV', settings: ['maxSize' => 1]), $this->upload('a.txt', $content))->isValid());
        // the site allows 1 MB: the editor cannot ask for more
        self::assertFalse($this->submit(new FileKind(ArrayConfigResolver::settings(['uploads.max_size' => 1])), new FormField('f', 'file', 's', 'CV', settings: ['maxSize' => 5]), $this->upload('a.txt', $content))->isValid());
        self::assertTrue($this->submit(new FileKind(ArrayConfigResolver::settings()), new FormField('f', 'file', 's', 'CV'), $this->upload('a.txt', $content))->isValid());
    }

    public function testTheSettingOfAFileCannotGoOverTheSite(): void
    {
        $kind = new FileKind(ArrayConfigResolver::settings(['uploads.max_size' => 3]));

        self::assertSame(0, $this->settingsErrors($kind, ['maxSize' => 3]));
        self::assertGreaterThan(0, $this->settingsErrors($kind, ['maxSize' => 4]));
        self::assertSame(3, $kind->describe()['settings'][0]['max']);
    }

    public function testNoFileIsNothingAndRequiredMeansAFile(): void
    {
        $kind = new FileKind(ArrayConfigResolver::settings());

        $field = new FormField('f', 'file', 's', 'CV');
        self::assertNull($kind->toAnswer($this->submit($kind, $field, null)->get('f')->getData(), $field)->value);
        self::assertFalse($this->submit($kind, new FormField('f', 'file', 's', 'CV', required: true), null)->isValid());
    }

    public function testAHiddenFieldCarriesTheValueOfTheEditor(): void
    {
        $kind = new HiddenKind();
        $field = new FormField('f', 'hidden', 's', 'Origin', settings: ['value' => 'campaign-42']);

        self::assertSame('campaign-42', $this->build($kind, $field)->get('f')->getData());
        self::assertSame(0, $this->settingsErrors($kind, ['value' => 'x']));
        self::assertGreaterThan(0, $this->settingsErrors($kind, ['value' => str_repeat('a', 256)]));
    }

    public function testAParagraphIsNotAnInput(): void
    {
        $kind = new ParagraphKind();
        $field = new FormField('f', 'paragraph', 's', 'Read this first.');

        self::assertFalse($kind->isInput());

        $builder = Forms::createFormFactoryBuilder()->getFormFactory()->createNamedBuilder('form', FormType::class);
        $kind->buildFormField($builder, $field, 'f');
        self::assertFalse($builder->has('f'));

        $this->expectException(LogicException::class);
        $kind->toAnswer(null, $field);
    }
}
