if ("IntersectionObserver" in window && !matchMedia("(prefers-reduced-motion: reduce)").matches) {
    const reveal = new IntersectionObserver((entries, observer) => {
        for (const entry of entries) {
            if (!entry.isIntersecting) continue;
            entry.target.classList.add("enter");
            observer.unobserve(entry.target);
        }
    }, { threshold: 0.08 });

    document.querySelectorAll(".reveal").forEach(section => reveal.observe(section));
}

const resume = document.querySelector(".resume-dialog");
const resumeTrigger = document.querySelector("[data-resume-trigger]");
if (resume && resumeTrigger) {
    resumeTrigger.addEventListener("click", event => {
        event.preventDefault();
        resume.showModal();
    });
    resume.querySelector("[data-resume-close]").addEventListener("click", () => resume.close());
    resume.addEventListener("close", () => resumeTrigger.focus());
}

const header = document.querySelector(".header");
const sectionLinks = [...document.querySelectorAll(".nav a[href^='#'], .contents a[href^='#']")];
const sections = [...document.querySelectorAll(".section[id]")];
let activeSection;
let scrollFrame;

function updateNavigation() {
    scrollFrame = undefined;
    const threshold = header.getBoundingClientRect().bottom + 32;
    let current;
    for (const section of sections) {
        if (section.getBoundingClientRect().top > threshold) break;
        current = section;
    }
    const page = document.scrollingElement;
    if (page.scrollTop > 0 && page.scrollTop + page.clientHeight >= page.scrollHeight - 2) {
        current = sections.at(-1);
    }
    if (current === activeSection) return;
    activeSection = current;
    for (const link of sectionLinks) {
        if (current && link.hash === "#" + current.id) {
            link.setAttribute("aria-current", "location");
        } else {
            link.removeAttribute("aria-current");
        }
    }
}

function scheduleNavigationUpdate() {
    if (scrollFrame === undefined) scrollFrame = requestAnimationFrame(updateNavigation);
}

window.addEventListener("scroll", scheduleNavigationUpdate, { passive: true });
window.addEventListener("resize", scheduleNavigationUpdate);
window.addEventListener("pageshow", scheduleNavigationUpdate);
updateNavigation();
