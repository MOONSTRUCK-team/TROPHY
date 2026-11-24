<section id="contact" class="project-contact" aria-labelledby="project-contact-heading">
    <div class="project-contact-inner">
        <div>
            <p class="eyebrow">Contact Us</p>
            <h2 id="project-contact-heading">Let's talk</h2>
        </div>
        <address class="project-contact-details">
            <dl>
                <div><dt>Project coordinator</dt><dd>{{ config('contact.institution') }}</dd></div>
                <div><dt>Address</dt><dd>{{ config('contact.address') }}</dd></div>
                <div><dt>Telephone</dt><dd><a href="tel:{{ config('contact.phone_link') }}">{{ config('contact.phone') }}</a></dd></div>
                <div><dt>Email</dt><dd><a href="mailto:{{ config('contact.email') }}">{{ config('contact.email') }}</a></dd></div>
            </dl>
        </address>
    </div>
</section>
