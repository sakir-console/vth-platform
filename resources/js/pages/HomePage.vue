<script setup lang="ts">
/** The approved public homepage, in the approved section order. */
import DemoExamSection from '@/components/home/DemoExamSection.vue';
import DownloadCTA from '@/components/home/DownloadCTA.vue';
import FAQSection from '@/components/home/FAQSection.vue';
import FeaturesCarousel from '@/components/home/FeaturesCarousel.vue';
import HeroSection from '@/components/home/HeroSection.vue';
import HowItWorksSection from '@/components/home/HowItWorksSection.vue';
import LessonTicker from '@/components/home/LessonTicker.vue';
import PartnersSection from '@/components/home/PartnersSection.vue';
import PackagesSection from '@/components/home/PackagesSection.vue';
import SubjectGuidelinesSection from '@/components/home/SubjectGuidelinesSection.vue';
import SubjectsSection from '@/components/home/SubjectsSection.vue';
import TestimonialsSection from '@/components/home/TestimonialsSection.vue';
import VTHImpactSection from '@/components/home/VTHImpactSection.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
</script>

<template>
    <PublicLayout>
        <HeroSection />
        <LessonTicker />
        <HowItWorksSection />
        <SubjectsSection />
        <FeaturesCarousel />
        <DemoExamSection />
        <!--<PackagesSection />-->
        <VTHImpactSection />
        <SubjectGuidelinesSection />
        <!--<TestimonialsSection />-->
        <!--<FAQSection />-->
        <!--<DownloadCTA />-->
        <PartnersSection />
    </PublicLayout>
</template>
