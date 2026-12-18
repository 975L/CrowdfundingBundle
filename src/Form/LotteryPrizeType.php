<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Form;

use c975L\CrowdfundingBundle\Entity\LotteryPrize;
use c975L\CrowdfundingBundle\Form\Util\CrowdfundingTranslationBuilder;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class LotteryPrizeType extends AbstractType
{
    // Null only where a type is built by hand, a test reading its fields: the container always hands it over
    public function __construct(
        private readonly ?CrowdfundingTranslationBuilder $translationBuilder = null,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // A language screen offers what a language may change and nothing else: a prize's rank is the same in every language
        $locale = $options['translation_locale'] ?? null;
        if (null !== $locale) {
            $this->translationBuilder?->build($builder, $locale, [
                'title' => [TextType::class, 'label.title'],
                'description' => [TextareaType::class, 'label.description'],
            ]);

            return;
        }

        $builder
            // The suggested names are drawn by the edit screen (see _suggestions.html.twig): a datalist proposes, the field stays free text
            ->add('title', TextType::class, [
                // An emptied field reaches the entity's NotBlank rather than a setter refusing null
                'empty_data' => '',
                'label' => 'label.title',
                'required' => true,
                'attr' => [
                    'list' => 'crowdfunding-prize-titles',
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'label.description',
                'required' => true,
                // Opt-in marker read by the block form theme, which is what puts Donovan under a plain textarea
                'attr' => ['rows' => 3, 'data-ai-rephrase' => true],
            ])
            ->add('rank', ChoiceType::class, [
                'label' => 'label.prize_rank',
                'choices' => [
                    'Prize #1 (Grand Prize)' => 1,
                    'Prize #2' => 2,
                    'Prize #3' => 3,
                    'Prize #4' => 4,
                    'Prize #5' => 5,
                ],
                'required' => true,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => LotteryPrize::class,
            'translation_domain' => 'crowdfunding',
            // A language code opens the row's language screen: its texts alone, unmapped (see CrowdfundingTranslationBuilder)
            'translation_locale' => null,
        ]);
        $resolver->setAllowedTypes('translation_locale', ['null', 'string']);
    }
}
