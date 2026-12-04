<?php

namespace phpunit\Unit\Form\Type;

use Lle\CruditBundle\Form\Type\CKEditorType;
use Lle\CruditBundle\Service\SanitizerService;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Test\TypeTestCase;

class CKEditorTypeTest extends TypeTestCase
{
    public function testSubmittedHtmlIsSanitized(): void
    {
        $form = $this->createForm();
        $form->submit('<p>text<img src="x" onerror="alert(1)"><a href="javascript:alert(1)">link</a></p>');

        self::assertIsString($form->getData());
        self::assertStringContainsString('<p>text', $form->getData());
        self::assertStringNotContainsString('onerror', $form->getData());
        self::assertStringNotContainsString('javascript:', $form->getData());
    }

    public function testNullStaysNull(): void
    {
        $form = $this->createForm();
        $form->submit(null);

        self::assertNull($form->getData());
    }

    /**
     * The listener of CKEditorType on a textarea: the FOS parent type needs the CKEditor configuration.
     */
    private function createForm(): FormInterface
    {
        $builder = $this->factory->createBuilder(TextareaType::class);
        (new CKEditorType(new SanitizerService()))->buildForm($builder, []);

        return $builder->getForm();
    }
}
