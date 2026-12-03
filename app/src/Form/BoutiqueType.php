<?php

namespace App\Form;

use App\Entity\Boutique;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PositiveOrZero;

class BoutiqueType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom',
                'empty_data' => '',
                'constraints' => [
                    new NotBlank(),
                    new Length(max: 100),
                ],
            ])
            ->add('adresse', TextType::class, [
                'label' => 'Adresse',
                'empty_data' => '',
                'constraints' => [
                    new NotBlank(),
                    new Length(max: 255),
                ],
            ])
            // seuil saisi en euros, stocké en centimes
            ->add('seuilEcart', MoneyType::class, [
                'label' => "Seuil d'écart",
                'currency' => 'EUR',
                'divisor' => 100,
                'input' => 'integer',
                'empty_data' => '0',
                'constraints' => [
                    new PositiveOrZero(),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Boutique::class,
        ]);
    }
}
