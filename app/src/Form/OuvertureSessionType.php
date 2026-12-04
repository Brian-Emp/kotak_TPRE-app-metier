<?php

namespace App\Form;

use App\Entity\Caisse;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PositiveOrZero;

class OuvertureSessionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('caisse', EntityType::class, [
                'class' => Caisse::class,
                'choices' => $options['caisses'],
                'choice_label' => fn(Caisse $caisse) => $caisse->getBoutique()->getNom() . ' - ' . $caisse->getLibelle(),
                'label' => 'Caisse',
                'placeholder' => 'Choisir une caisse',
                'constraints' => [
                    new NotBlank(message: 'Choisissez une caisse.'),
                ],
            ])
            // fond saisi en euros, stocké en centimes
            ->add('fondInitial', MoneyType::class, [
                'label' => 'Fond de caisse',
                'currency' => 'EUR',
                'divisor' => 100,
                'input' => 'integer',
                'constraints' => [
                    new NotBlank(message: 'Saisissez le fond de caisse.'),
                    new PositiveOrZero(message: 'Le fond de caisse ne peut pas être négatif.'),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('caisses');
        $resolver->setAllowedTypes('caisses', 'array');
    }
}
