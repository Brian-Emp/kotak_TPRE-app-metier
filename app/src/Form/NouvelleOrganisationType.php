<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Form\Extension\Core\Type\TextType;

class NouvelleOrganisationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('raisonSociale', TextType::class, [
                'label' => 'Raison sociale',
                'constraints' => [new NotBlank(), new Length(max: 255)],
            ])
            ->add('identifiantClient', TextType::class, [
                'label' => 'Identifiant client',
                'constraints' => [new NotBlank(), new Length(max: 30)],
            ])
            ->add('nomGerante', TextType::class, [
                'label' => 'Nom du / de la gérant(e)',
                'constraints' => [new NotBlank(), new Length(max: 100)],
            ])
            ->add('emailGerante', EmailType::class, [
                'label' => 'Courriel du / de la gérant(e)',
                'constraints' => [new NotBlank(), new Email(), new Length(max: 180)],
            ])
            ->add('motDePasse', PasswordType::class, [
                'label' => 'Mot de passe',
                'constraints' => [new NotBlank(), new Length(min: 8)],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
        ]);
    }
}
